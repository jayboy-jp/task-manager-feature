import type { RequestHandler } from 'express';

/** The API only returns JSON that must never be cached or sniffed as something else. */
export const securityHeaders: RequestHandler = (_req, res, next) => {
  res.setHeader('Cache-Control', 'no-store');
  res.setHeader('X-Content-Type-Options', 'nosniff');
  next();
};
