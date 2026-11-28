import { defineConfig } from 'vitest/config';

export default defineConfig({
  test: {
    environment: 'node',
    include: ['tests/**/*.test.ts'],
    globalSetup: ['tests/globalSetup.ts'],
    // Every test file shares one Postgres database, so files run one after the other.
    pool: 'forks',
    fileParallelism: false,
    poolOptions: { forks: { singleFork: true } },
    testTimeout: 15_000,
    env: { LOG_LEVEL: 'silent' },
  },
});
