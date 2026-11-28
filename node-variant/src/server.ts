import { loadConfig } from './config.js';
import { createPool } from './db/pool.js';
import { createLogger } from './logger.js';
import { createApp } from './app.js';

const config = loadConfig();
const logger = createLogger(config.LOG_LEVEL);
const db = createPool(config);
const server = createApp({ config, db, logger }).listen(config.PORT, () => {
  logger.info('listening', { port: config.PORT });
});

// Docker sends SIGTERM on `compose stop`: stop accepting connections, let in-flight requests finish, close the pool.
function shutdown(signal: string): void {
  logger.info('shutting down', { signal });
  server.close(() => {
    void db.end().finally(() => process.exit(0));
  });
  setTimeout(() => process.exit(1), 10_000).unref();
}
process.on('SIGTERM', () => { shutdown('SIGTERM'); });
process.on('SIGINT', () => { shutdown('SIGINT'); });
