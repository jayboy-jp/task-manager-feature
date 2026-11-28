import { TasksWorkspace } from '@/features/tasks/components/TasksWorkspace';

/** Admin "all tasks": the tasks workspace with everyone's tasks, an owner column and filter, and assignment. */
export default function AdminTasksPage() {
  return <TasksWorkspace scope="all" />;
}
