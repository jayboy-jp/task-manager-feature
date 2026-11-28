import { errors, jwtVerify } from 'jose';
import type { RequestHandler } from 'express';
import type { Config } from '../config.js';
import { HttpError } from '../errors.js';

export type Role = 'admin' | 'user';

export interface AuthUser {
  id: number;
  role: Role;
}

const BEARER = /^Bearer +(\S+)$/i;

/**
 * Verifies the access token issued by the PHP API (docs/architecture.md section 6.2).
 *
 * Differences from the PHP middleware, both deliberate:
 *  - It never touches the database for authentication. The user id and the role come from the signed claims, so a
 *    demoted, deactivated or revoked account keeps working here until its token expires (at most 15 minutes).
 *  - There is no `tokens_valid_after` check for the same reason.
 * Everything that can be checked without a database is checked: signature, `alg` pinned to HS256 (this also
 * blocks `alg: none` and HS/RS confusion), `iss`, `aud`, `exp` (required), and the shape of `sub` and `role`.
 */
export function authenticate(config: Pick<Config, 'JWT_SECRET' | 'JWT_ISSUER' | 'JWT_AUDIENCE'>): RequestHandler {
  const key = new TextEncoder().encode(config.JWT_SECRET);

  return async (req, _res, next) => {
    const match = BEARER.exec(req.get('Authorization') ?? '');
    if (match?.[1] === undefined) {
      throw HttpError.unauthorized('token_missing', 'Authentication is required.');
    }

    let payload;
    try {
      ({ payload } = await jwtVerify(match[1], key, {
        algorithms: ['HS256'],
        issuer: config.JWT_ISSUER,
        audience: config.JWT_AUDIENCE,
        requiredClaims: ['exp', 'sub'],
      }));
    } catch (error) {
      if (error instanceof errors.JWTExpired) {
        throw HttpError.unauthorized('token_expired', 'The access token has expired.');
      }
      throw HttpError.unauthorized('token_invalid', 'The access token is invalid.');
    }

    const id = typeof payload.sub === 'string' && /^[1-9]\d{0,15}$/.test(payload.sub) ? Number(payload.sub) : null;
    const role = payload['role'];
    if (id === null || (role !== 'admin' && role !== 'user')) {
      throw HttpError.unauthorized('token_invalid', 'The access token is invalid.');
    }

    req.auth = { id, role };
    next();
  };
}
