import type { AuthUser } from './middleware/auth.js';

declare global {
  namespace Express {
    interface Request {
      /** Set by requestId middleware on every request. */
      requestId: string;
      /** Set by authenticate() on protected routes. */
      auth?: AuthUser;
    }
  }
}
