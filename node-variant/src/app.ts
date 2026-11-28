import express, { type Express } from 'express';
import { VERSION, type Config } from './config.js';
import { pingDatabase, type Db } from './db/pool.js';
import { HttpError } from './errors.js';
import type { Logger } from './logger.js';
import { accessLog } from './middleware/accessLog.js';
import { authenticate } from './middleware/auth.js';
import { errorHandler, methodNotAllowed, notFound } from './middleware/errorHandler.js';
import { requestId } from './middleware/requestId.js';
import { securityHeaders } from './middleware/securityHeaders.js';
import { TaskRepository } from './repository/taskRepository.js';
import { taskRoutes } from './routes/tasks.js';

export interface AppDeps {
  config: Pick<Config, 'JWT_SECRET' | 'JWT_ISSUER' | 'JWT_AUDIENCE'>;
  db: Db;
  logger: Logger;
  /** Injectable so tests can pin "today". */
  now?: () => Date;
}

/** Builds the Express app. Nothing here listens on a port, so tests can drive it with supertest. */
export function createApp({ config, db, logger, now = () => new Date() }: AppDeps): Express {
  const app = express();
  app.disable('x-powered-by');
  // Behind nginx or a load balancer in production; not needed for this service's own logic.
  app.use(requestId, securityHeaders, accessLog(logger));

  app.get('/api/health', async (_req, res) => {
    if (!(await pingDatabase(db))) throw new HttpError(503, 'service_unavailable', 'The service is temporarily unavailable.');
    res.json({ data: { status: 'ok', version: VERSION, time: now().toISOString().replace(/\.\d{3}Z$/, 'Z'), checks: { database: 'ok' } } });
  });
  app.all('/api/health', methodNotAllowed('GET, HEAD'));

  app.use('/api/tasks', taskRoutes(new TaskRepository(db), authenticate(config), now));
  app.use(notFound);
  app.use(errorHandler(logger));
  return app;
}
