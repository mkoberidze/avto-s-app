import { createInterface } from "node:readline/promises";

export function createPermissionApprover() {
    const readline = createInterface({
        input: process.stdin,
        output: process.stderr,
    });
    let pending = Promise.resolve();

    return {
        onRequest(request, invocation) {
            const answer = pending.then(async () => {
                const taskLabel = invocation.sessionId;
                const summary = invocation.commandSummary
                    ? `\nCommand summary: ${invocation.commandSummary}`
                    : "";
                process.stderr.write(
                    `\nPermission request for session ${taskLabel}${summary}\n` +
                        `${JSON.stringify(request, null, 2)}\n`
                );
                const response = await readline.question(
                    "Approve this action once? [y/N] "
                );
                return response.trim().toLowerCase() === "y"
                    ? { kind: "approve-once" }
                    : { kind: "reject", feedback: "The user declined this action." };
            });
            pending = answer.then(
                () => undefined,
                () => undefined
            );
            return answer;
        },
        close() {
            readline.close();
        },
    };
}
