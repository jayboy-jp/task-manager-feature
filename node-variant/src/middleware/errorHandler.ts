import type { ErrorRequestHandler, RequestHandler } from 'express';
import { isUnavailable } from '../db/pool.js';
import { HttpError, type ErrorCode } from '../errors.js';
import type { Logger } from '../logger.js';

export const notFound: RequestHandler = () => {
  throw HttpError.notFound();
};

/** For routes that exist but not for this verb. */
export function methodNotAllowed(allow: string): RequestHandler {
  return () => {
    throw new HttpError(405, 'method_not_allowed', `Method not allowed. Allowed methods are ${allow}.`, undefined, { Allow: allow });
  };
}

function send(
  res: Parameters<ErrorRequestHandler>[2],
  requestId: string,
  status: number,
  code: ErrorCode,
  message: string,
  fields?: Record<string, string[]>,
  headers: Record<string, string> = {},
): void {
  res.status(status).set(headers).json({ error: { code, message, ...(fields ? { fields } : {}), request_id: requestId } });
}

/**
 * Last middleware: every failure leaves as the same envelope the PHP API uses. Unknown errors are logged with the
 * request id and answered with a generic body, never a stack trace or SQL.
 */
export function errorHandler(logger: Logger): ErrorRequestHandler {
  return (error: unknown, req, res, next) => {
    if (res.headersSent) {
      next(error);
      return;
    }
    if (error instanceof HttpError) {
      send(res, req.requestId, error.status, error.code, error.message, error.fields, error.headers);
      return;
    }
    // Express itself reports an undecodable path segment (e.g. /api/tasks/%E0%A4%A) as a 400.
    if (error instanceof URIError || (error as { status?: unknown }).status === 400) {
      send(res, req.requestId, 404, 'not_found', 'The requested resource was not found.');
      return;
    }
    if (isUnavailable(error)) {
      logger.error('database unavailable', { request_id: req.requestId, error: error instanceof Error ? error.message : String(error) });
      send(res, req.requestId, 503, 'service_unavailable', 'The service is temporarily unavailable.');
      return;
    }
    logger.error('unhandled error', { request_id: req.requestId, error: error instanceof Error ? (error.stack ?? error.message) : String(error) });
    send(res, req.requestId, 500, 'internal_error', 'An unexpected error occurred.');
  };
}
