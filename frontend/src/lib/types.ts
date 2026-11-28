import type { components } from '@/lib/api-types';

type Schemas = components['schemas'];

/** Domain aliases over the generated OpenAPI types (`npm run gen:api`), so features never import api-types directly for the basics. */
export type User = Schemas['User'];
export type UserRole = Schemas['UserRole'];
export type Task = Schemas['Task'];
export type TaskStatus = Schemas['TaskStatus'];
export type TaskPriority = Schemas['TaskPriority'];
export type TaskCategory = Schemas['TaskCategory'];
export type StatusCounts = Schemas['StatusCounts'];
export type AuthSession = Schemas['AuthSession'];
export type PaginationMeta = Schemas['PaginationMeta'];
export type ErrorCode = Schemas['ErrorCode'];

/** The `{ data, meta }` envelope every successful API response uses. */
export interface Envelope<T, M = unknown> {
  data: T;
  meta: M;
}
