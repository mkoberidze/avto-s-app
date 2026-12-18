# Copilot parallel-agent workflow

This standalone Node.js CLI runs independent Copilot SDK sessions in parallel.
Each task gets a role-specific prompt and its own temporary Git worktree and
branch. Tool-permission requests are shown in the terminal and require a
one-time approval. The CLI does not merge or delete agent branches.

## Requirements

- Node.js `^20.19.0` or `>=22.12.0`
- Git
- An authenticated Copilot account available to the SDK runtime

## Setup

```bash
cd tools/copilot-agents
npm install
cp tasks.example.json tasks.json
```

Edit `tasks.json` with independent assignments. Keep tasks that depend on each
other in separate runs: every task starts from the same commit, so one worker
cannot see another worker's unmerged changes.

```json
{
  "tasks": [
    {
      "id": "backend",
      "role": "backend",
      "task": "Implement the backend portion of the feature."
    },
    {
      "id": "tests",
      "role": "tests",
      "task": "Add tests for an independent behavior in the same feature."
    }
  ]
}
```

Available role prompts are in `roles/`. Add a `<role>.md` file to define a
custom role. Task IDs and role names must be lowercase kebab-case.

## Run

Run from the target Git repository (or specify `--repo`):

```bash
npm start -- --tasks tasks.json --max-parallel 2
```

The target repository must be clean. This prevents local or untracked changes
from being silently omitted: all workers start from the selected commit
(`HEAD` by default). Use `--base <git-ref>` to select a different clean base.
Run this in an interactive terminal; the CLI asks before approving each
permission request.

Agent branches and worktrees are kept after the run. Review each branch, then
merge or cherry-pick the work you want. Worktrees are created under
`$TMPDIR/copilot-sdk-agent-workflow/`; remove a worktree only after reviewing
or integrating its changes:

```bash
git worktree list
git worktree remove /path/printed/by/the/runner
```

The CLI returns a non-zero exit code if a worker fails. Failed worker worktrees
are also retained for inspection.

## Verify the runner

```bash
npm test
```
