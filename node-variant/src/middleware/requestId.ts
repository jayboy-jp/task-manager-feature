import { randomBytes } from 'node:crypto';
import type { RequestHandler } from 'express';

// Same rule as the PHP API: a client may supply its own id, otherwise one is generated.
const CLIENT_ID = /^[A-Za-z0-9._-]{8,64}$/;

export const requestId: RequestHandler = (req, res, next) => {
  const supplied = req.get('X-Request-Id');
  req.requestId = supplied !== undefined && CLIENT_ID.test(supplied) ? supplied : randomBytes(8).toString('hex');
  res.setHeader('X-Request-Id', req.requestId);
  next();
};
