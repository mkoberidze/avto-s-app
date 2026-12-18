import { readFile } from "node:fs/promises";

const slugPattern = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

export function parseArgs(args) {
    const options = {
        tasksPath: "tasks.json",
        repoPath: process.cwd(),
        maxParallel: 2,
        baseRef: "HEAD",
    };

    for (let index = 0; index < args.length; index += 1) {
        const argument = args[index];
        if (argument === "--help" || argument === "-h") {
            options.help = true;
            continue;
        }

        const values = {
            "--tasks": "tasksPath",
            "--repo": "repoPath",
            "--max-parallel": "maxParallel",
            "--base": "baseRef",
        };
        const key = values[argument];
        if (!key) {
            throw new Error(`Unknown option: ${argument}`);
        }

        const value = args[index + 1];
        if (!value || value.startsWith("--")) {
            throw new Error(`Expected a value after ${argument}`);
        }
        options[key] = key === "maxParallel" ? Number(value) : value;
        index += 1;
    }

    if (!Number.isInteger(options.maxParallel) || options.maxParallel < 1) {
        throw new Error("--max-parallel must be a positive integer");
    }
    if (options.baseRef.startsWith("-")) {
        throw new Error("--base cannot start with a hyphen");
    }

    return options;
}

export function validateTasks(config) {
    if (!config || typeof config !== "object" || !Array.isArray(config.tasks)) {
        throw new Error('Task file must contain a "tasks" array');
    }
    if (config.tasks.length === 0) {
        throw new Error("Add at least one task to the task file");
    }

    const ids = new Set();
    return config.tasks.map((task, index) => {
        if (!task || typeof task !== "object") {
            throw new Error(`Task ${index + 1} must be an object`);
        }
        if (typeof task.id !== "string" || !slugPattern.test(task.id)) {
            throw new Error(`Task ${index + 1} needs a lowercase kebab-case id`);
        }
        if (ids.has(task.id)) {
            throw new Error(`Duplicate task id: ${task.id}`);
        }
        ids.add(task.id);

        if (typeof task.role !== "string" || !slugPattern.test(task.role)) {
            throw new Error(`Task "${task.id}" needs a lowercase kebab-case role`);
        }
        if (typeof task.task !== "string" || task.task.trim().length === 0) {
            throw new Error(`Task "${task.id}" needs a non-empty task description`);
        }

        return { id: task.id, role: task.role, task: task.task.trim() };
    });
}

export async function loadTasks(tasksPath) {
    let config;
    try {
        config = JSON.parse(await readFile(tasksPath, "utf8"));
    } catch (error) {
        throw new Error(`Could not read task file "${tasksPath}": ${error.message}`, {
            cause: error,
        });
    }
    return validateTasks(config);
}
