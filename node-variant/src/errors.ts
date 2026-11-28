/** Error codes shared with the PHP API (docs/openapi.yaml, ErrorCode). Only the ones this service can emit. */
export type ErrorCode =
  | 'invalid_query'
  | 'token_missing'
  | 'token_invalid'
  | 'token_expired'
  | 'forbidden'
  | 'not_found'
  | 'method_not_allowed'
  | 'internal_error'
  | 'service_unavailable';

/** A failure that maps to an HTTP status and the standard error envelope. */
export class HttpError extends Error {
  constructor(
    readonly status: number,
    readonly code: ErrorCode,
    message: string,
    readonly fields?: Record<string, string[]>,
    readonly headers: Record<string, string> = {},
  ) {
    super(message);
    this.name = 'HttpError';
  }

  static invalidQuery(fields: Record<string, string[]>): HttpError {
    return new HttpError(400, 'invalid_query', 'One or more query parameters are invalid.', fields);
  }

  static unauthorized(code: 'token_missing' | 'token_invalid' | 'token_expired', message: string): HttpError {
    const challenge =
      code === 'token_missing'
        ? 'Bearer realm="task-manager-api"'
        : 'Bearer realm="task-manager-api", error="invalid_token"';
    return new HttpError(401, code, message, undefined, { 'WWW-Authenticate': challenge });
  }

  static forbidden(message = 'You do not have permission to access this resource.'): HttpError {
    return new HttpError(403, 'forbidden', message);
  }

  static notFound(): HttpError {
    return new HttpError(404, 'not_found', 'The requested resource was not found.');
  }
}
