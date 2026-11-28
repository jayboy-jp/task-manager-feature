import { ApiError } from '@/lib/api-client';

export const GENERIC_ERROR = 'Something went wrong on our side. Try again.';
export const NETWORK_ERROR = "Can't reach the server. Check your connection and try again.";

/** A short, user-facing sentence for any thrown value. Never leaks server internals. */
export function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 0) return NETWORK_ERROR;
    if (error.status === 403) return "You don't have access to this.";
    if (error.status === 429) {
      return error.retryAfter
        ? `Too many attempts. Try again in ${Math.max(1, Math.ceil(error.retryAfter / 60))} min.`
        : 'Too many attempts. Try again in a moment.';
    }
    if (error.status >= 500) return GENERIC_ERROR;
    return error.message || GENERIC_ERROR;
  }
  return GENERIC_ERROR;
}

/** The request id to quote to support, when the server sent one. */
export function requestIdOf(error: unknown): string | undefined {
  return error instanceof ApiError ? error.requestId : undefined;
}

/** First message per field, ready for react-hook-form's `setError`. */
export function firstFieldErrors(error: unknown): Record<string, string> {
  if (!(error instanceof ApiError) || !error.fields) return {};
  return Object.fromEntries(
    Object.entries(error.fields)
      .map(([field, messages]) => [field, messages[0]] as const)
      .filter((entry): entry is readonly [string, string] => typeof entry[1] === 'string'),
  );
}
