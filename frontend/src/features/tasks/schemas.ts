import { z } from 'zod';
import { CATEGORIES, DESCRIPTION_MAX, PRIORITIES, STATUSES, TITLE_MAX } from './constants';

/** True for a real calendar day in YYYY-MM-DD within the range the API accepts (1970-2100). */
export function isRealDate(value: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const [y = 0, m = 1, d = 1] = value.split('-').map(Number);
  const date = new Date(Date.UTC(y, m - 1, d));
  const valid = date.getUTCFullYear() === y && date.getUTCMonth() === m - 1 && date.getUTCDate() === d;
  return valid && y >= 1970 && y <= 2100;
}

/**
 * Mirrors the server rules (TaskCreate in openapi.yaml). The form works with plain strings
 * ('' = not set) because that is what inputs produce; `toCreatePayload` / `toPatch` convert to the API shape.
 * The server stays the authority: its 422 `fields` are shown on the same inputs.
 */
export const taskFormSchema = z.object({
  title: z
    .string()
    .trim()
    .min(1, 'Give your task a title')
    .max(TITLE_MAX, `Keep the title to ${TITLE_MAX} characters or fewer`),
  description: z
    .string()
    .max(DESCRIPTION_MAX, `Keep the description to ${DESCRIPTION_MAX} characters or fewer`),
  status: z.enum(STATUSES),
  priority: z.enum(PRIORITIES),
  category: z.union([z.enum(CATEGORIES), z.literal('')]),
  due_date: z.string().refine((value) => value === '' || isRealDate(value), 'Pick a valid date'),
  /** Owner id as a string ('' = not an admin, nothing to send). */
  user_id: z.string(),
});

export type TaskFormValues = z.infer<typeof taskFormSchema>;

/** The fields Smart add previews and edits; the rest keep their defaults. */
export const previewFormSchema = taskFormSchema.pick({
  title: true,
  description: true,
  priority: true,
  category: true,
  due_date: true,
});

export type PreviewFormValues = z.infer<typeof previewFormSchema>;
