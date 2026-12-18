export async function runWithConcurrency(items, limit, worker) {
    if (!Number.isInteger(limit) || limit < 1) {
        throw new Error("Concurrency limit must be a positive integer");
    }

    const results = new Array(items.length);
    let nextIndex = 0;
    const workerCount = Math.min(limit, items.length);

    await Promise.all(
        Array.from({ length: workerCount }, async () => {
            while (nextIndex < items.length) {
                const index = nextIndex;
                nextIndex += 1;
                results[index] = await worker(items[index], index);
            }
        })
    );

    return results;
}
