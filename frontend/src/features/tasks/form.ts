import type { Task } from '@/lib/types';
import type { TaskPayload } from './api';
import type { TaskFormValues } from './schemas';

export const EMPTY_FORM: TaskFormValues = {
  title: '',
  description: '',
  status: 'todo',
  priority: 'medium',
  category: '',
  due_date: '',
  user_id: '',
};

export function toFormValues(task: Task): TaskFormValues {
  return {
    title: task.title,
    description: task.description ?? '',
    status: task.status,
    priority: task.priority,
    category: task.category ?? '',
    due_date: task.due_date ?? '',
    user_id: String(task.user_id),
  };
}

/** The editable fields as the API wants them: '' becomes null, the owner a number. */
function toApiFields(values: TaskFormValues): Required<TaskPayload> {
  return {
    title: values.title.trim(),
    description: values.description.trim() === '' ? null : values.description.trim(),
    status: values.status,
    priority: values.priority,
    category: values.category === '' ? null : values.category,
    due_date: values.due_date === '' ? null : values.due_date,
    user_id: Number(values.user_id),
  };
}

/** POST body. Empty optional fields are left out; `user_id` only when an admin picked someone other than themselves. */
export function toCreatePayload(values: TaskFormValues, currentUserId: number): TaskPayload {
  const { description, category, due_date, user_id, ...rest } = toApiFields(values);
  return {
    ...rest,
    ...(description !== null && { description }),
    ...(category !== null && { category }),
    ...(due_date !== null && { due_date }),
    ...(user_id > 0 && user_id !== currentUserId && { user_id }),
  };
}

/** PATCH body: only the fields the user changed (the form's dirty fields), so a stale form never overwrites newer data. */
export function toPatch(values: TaskFormValues, dirty: ReadonlyArray<keyof TaskFormValues>): TaskPayload {
  const fields = toApiFields(values);
  const patch: Record<string, TaskPayload[keyof TaskPayload]> = {};
  for (const key of dirty) patch[key] = fields[key];
  return patch as TaskPayload;
}
