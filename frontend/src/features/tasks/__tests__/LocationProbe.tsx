import { useLocation } from 'react-router';

/** Test-only: exposes the router location so tests can assert on the URL. */
export function LocationProbe() {
  const { pathname, search } = useLocation();
  return <output data-testid="location">{`${pathname}${search}`}</output>;
}
