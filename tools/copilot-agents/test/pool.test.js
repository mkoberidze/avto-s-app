import test from "node:test";
import assert from "node:assert/strict";
import { runWithConcurrency } from "../src/pool.js";

test("runs tasks concurrently without exceeding the configured limit", async () => {
    let active = 0;
    let peak = 0;
    const results = await runWithConcurrency([1, 2, 3, 4], 2, async (value) => {
        active += 1;
        peak = Math.max(peak, active);
        await new Promise((resolve) => setTimeout(resolve, 10));
        active -= 1;
        return value * 2;
    });

    assert.equal(peak, 2);
    assert.deepEqual(results, [2, 4, 6, 8]);
});
