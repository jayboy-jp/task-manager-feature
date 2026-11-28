import { act, renderHook } from '@testing-library/react';
import type { ReactNode } from 'react';
import { MemoryRouter, useLocation } from 'react-router';
import { useUrlState } from '@/hooks/use-url-state';

const wrapper = (initial: string) =>
  function Wrapper({ children }: { children: ReactNode }) {
    return <MemoryRouter initialEntries={[initial]}>{children}</MemoryRouter>;
  };

function setup(initial: string) {
  return renderHook(
    () => {
      const state = useUrlState();
      const location = useLocation();
      return { ...state, search: location.search };
    },
    { wrapper: wrapper(initial) },
  );
}

describe('useUrlState', () => {
  it('reads the current query string', () => {
    const { result } = setup('/tasks?status=done&page=2');
    expect(result.current.params.get('status')).toBe('done');
    expect(result.current.params.get('page')).toBe('2');
  });

  it('merges a patch and keeps untouched keys', () => {
    const { result } = setup('/tasks?status=done');
    act(() => result.current.update({ priority: 'high', page: 3 }));
    expect(new URLSearchParams(result.current.search).toString()).toBe('status=done&priority=high&page=3');
  });

  it('removes keys patched with null, undefined or an empty string', () => {
    const { result } = setup('/tasks?a=1&b=2&c=3&d=4');
    act(() => result.current.update({ a: null, b: undefined, c: '' }));
    expect(result.current.search).toBe('?d=4');
  });
});
