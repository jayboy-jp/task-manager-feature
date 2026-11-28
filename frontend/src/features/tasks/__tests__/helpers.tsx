import { screen } from '@testing-library/react';
import { Route, Routes } from 'react-router';
import { setAccessToken } from '@/lib/api-client';
import type { Task, User } from '@/lib/types';
import { addTask, db } from '@/test/mocks/db';
import { makeUser, renderWithProviders } from '@/test/test-utils';
import { TasksWorkspace } from '../components/TasksWorkspace';
import { LocationProbe } from './LocationProbe';

/** jsdom has no layout: answer `(min-width: Npx)` queries for a chosen viewport width. */
export function setViewport(width: number): void {
  window.matchMedia = ((query: string) => {
    const min = /min-width:\s*(\d+)px/.exec(query);
    return {
      matches: min ? width >= Number(min[1]) : false,
      media: query,
      onchange: null,
      addEventListener: () => undefined,
      removeEventListener: () => undefined,
      addListener: () => undefined,
      removeListener: () => undefined,
      dispatchEvent: () => false,
    } as MediaQueryList;
  }) as typeof window.matchMedia;
}

export const currentUrl = () => screen.getByTestId('location').textContent ?? '';

/** Signs `user` in for the mock API (the bearer token a real login would have stored). */
export function signIn(user: User): User {
  setAccessToken(`mock-access-${user.id}`);
  return user;
}

export function makeSignedInUser(overrides: Partial<User> = {}): User {
  return signIn(makeUser(overrides));
}

interface RenderOptions {
  user: User;
  route?: string;
  width?: number;
}

/** The workspace at both of its routes (`/tasks/*` and `/admin/tasks/*`), with a probe that exposes the URL. */
export function renderWorkspace({ user, route = '/tasks', width = 1400 }: RenderOptions) {
  setViewport(width);
  return renderWithProviders(
    <>
      <Routes>
        <Route path="/tasks/*" element={<TasksWorkspace scope="mine" />} />
        <Route path="/admin/tasks/*" element={<TasksWorkspace scope="all" />} />
      </Routes>
      <LocationProbe />
    </>,
    { user, route },
  );
}

export function seedTasks(
  ownerId: number,
  count: number,
  overrides: Partial<Omit<Task, 'id' | 'title' | 'user_id'>> = {},
) {
  return Array.from({ length: count }, (_, index) =>
    addTask({ title: `Task ${String(index + 1).padStart(2, '0')}`, user_id: ownerId, ...overrides }),
  );
}

export const taskCount = () => db.tasks.length;
