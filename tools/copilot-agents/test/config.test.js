import test from "node:test";
import assert from "node:assert/strict";
import { parseArgs, validateTasks } from "../src/config.js";

test("validates and trims task descriptions", () => {
    assert.deepEqual(
        validateTasks({
            tasks: [{ id: "api-work", role: "backend", task: "  Add endpoint tests  " }],
        }),
        [{ id: "api-work", role: "backend", task: "Add endpoint tests" }]
    );
});

test("rejects duplicate task ids", () => {
    assert.throws(
        () =>
            validateTasks({
                tasks: [
                    { id: "same-task", role: "backend", task: "First" },
                    { id: "same-task", role: "tests", task: "Second" },
                ],
            }),
        /Duplicate task id/
    );
});

test("rejects invalid concurrency values", () => {
    assert.throws(() => parseArgs(["--max-parallel", "0"]), /positive integer/);
});
