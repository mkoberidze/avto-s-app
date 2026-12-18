
#!/usr/bin/env node

import { execFile } from "node:child_process";
import { promisify } from "node:util";
import { randomUUID } from "node:crypto";
import { mkdir, readFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { CopilotClient, approveAll } from "@microsoft/copilot-sdk";
import { loadTasks, parseArgs } from "./config.js";
import { runWithConcurrency } from "./pool.js";

const execFileAsync = promisify(execFile);
const projectDirectory = path.resolve(
    path.dirname(fileURLToPath(import.meta.url)),
    ".."
);

function printHelp() {
    console.log(`Usage: npm start -- [options]

Options:
  --tasks <file>         JSON task file (default: tasks.json)
  --repo <directory>     Git repository (default: current directory)
  --base <git-ref>       Clean starting ref for every worktree (default: HEAD)
  --max-parallel <count> Maximum concurrent agents (default: 2)
  --help                 Show this help
`);
}

async function git(cwd, args) {
    const { stdout } = await execFileAsync("git", args, {
        cwd,
        encoding: "utf8",
        maxBuffer: 1024 * 1024,
    });

    return stdout.trim();
}

async function getRepositoryRoot(repoPath) {
    return git(repoPath, ["rev-parse", "--show-toplevel"]);
}

async function readRole(role) {
    const rolePath = path.join(projectDirectory, "roles", `${role}.md`);

    try {
        return await readFile(rolePath, "utf8");
    } catch (error) {
        if (error.code === "ENOENT") {
            throw new Error(
                `Role "${role}" has no prompt file. Add ${path.relative(projectDirectory, rolePath)}.`
            );
        }

        throw error;
    }
}

function makeTaskPrompt(task, worktreePath, baseCommit, rolePrompt) {
    return `${rolePrompt.trim()}

## Assignment

Task ID: ${task.id}
Starting commit: ${baseCommit}
Working directory: ${worktreePath}

Task:
${task.task}

Keep your changes limited to this assignment. Do not assume another task's
uncommitted changes are available; every agent has an isolated worktree.
Do not commit, push, deploy, or make changes outside the working directory.
Run the relevant checks and report changed files, results, and blockers.`;
}

async function createWorktrees(repoRoot, tasks, baseCommit, runId) {
    const runDirectory = path.join(
        tmpdir(),
        "copilot-sdk-agent-workflow",
        runId
    );

    await mkdir(runDirectory, { recursive: true });

    const worktrees = [];

    for (const task of tasks) {
        const branch = `agent-workflow/${runId}/${task.id}`;
        const worktreePath = path.join(runDirectory, task.id);

        await git(repoRoot, [
            "worktree",
            "add",
            "--quiet",
            "-b",
            branch,
            "--",
            worktreePath,
            baseCommit,
        ]);

        worktrees.push({
            task,
            branch,
            path: worktreePath,
        });
    }

    return worktrees;
}

async function runAgent(client, worktree, baseCommit, rolePrompt) {
    console.log(`[${worktree.task.id}] starting (${worktree.task.role})`);

    try {
        const session = await client.createSession({
            workingDirectory: worktree.path,
            systemMessage: {
                mode: "append",
                content: rolePrompt,
            },
            permissions: {
                onRequest: approveAll,
            },
        });

        try {
            const response = await session.sendAndWait(
                {
                    prompt: makeTaskPrompt(
                        worktree.task,
                        worktree.path,
                        baseCommit,
                        rolePrompt
                    ),
                },
                60 * 60 * 1000
            );

            if (!response?.data?.content) {
                throw new Error("The agent finished without a final response");
            }

            console.log(`[${worktree.task.id}] completed`);

            return {
                ...worktree,
                status: "completed",
                report: response.data.content,
            };
        } finally {
            await session.disconnect();
        }
    } catch (error) {
        console.error(`[${worktree.task.id}] failed: ${error.message}`);

        return {
            ...worktree,
            status: "failed",
            report: error.message,
        };
    }
}

async function main() {
    const options = parseArgs(process.argv.slice(2));

    if (options.help) {
        printHelp();
        return;
    }

    const tasks = await loadTasks(path.resolve(options.tasksPath));
    const repoRoot = await getRepositoryRoot(path.resolve(options.repoPath));

    const dirtyFiles = await git(repoRoot, [
        "status",
        "--porcelain",
        "--untracked-files=all",
    ]);

    if (dirtyFiles) {
        throw new Error(
            "The repository has uncommitted changes. Commit or stash them before starting " +
                "isolated worktrees; these tasks start from a commit and will not include local changes.\n" +
                dirtyFiles
        );
    }

    const baseCommit = await git(repoRoot, [
        "rev-parse",
        "--verify",
        `${options.baseRef}^{commit}`,
    ]);

    const rolePrompts = new Map(
        await Promise.all(
            [...new Set(tasks.map((task) => task.role))].map(async (role) => [
                role,
                await readRole(role),
            ])
        )
    );

    const runId = `${Date.now()}-${randomUUID().slice(0, 8)}`;

    const client = new CopilotClient({
        mode: "coding-agent",
        clientInfo: {
            applicationName: "copilot-parallel-agents",
        },
    });

    let results;
    let clientStarted = false;
    let shutdownFailed = false;

    try {
        await client.start();
        clientStarted = true;

        const worktrees = await createWorktrees(
            repoRoot,
            tasks,
            baseCommit,
            runId
        );

        results = await runWithConcurrency(
            worktrees,
            options.maxParallel,
            (worktree) =>
                runAgent(
                    client,
                    worktree,
                    baseCommit,
                    rolePrompts.get(worktree.task.role)
                )
        );
    } finally {
        if (clientStarted) {
            const stopErrors = await client.stop();

            for (const error of stopErrors) {
                console.error(
                    `Copilot runtime shutdown error: ${error.message}`
                );

                shutdownFailed = true;
            }
        }
    }

    console.log("\nAgent results:");

    for (const result of results) {
        console.log(
            `\n[${result.status}] ${result.task.id}\n` +
                `  branch: ${result.branch}\n` +
                `  worktree: ${result.path}\n` +
                `${result.report
                    .split("\n")
                    .map((line) => `  ${line}`)
                    .join("\n")}`
        );
    }

    if (
        shutdownFailed ||
        results.some((result) => result.status !== "completed")
    ) {
        process.exitCode = 1;
    }
}

main().catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
});
