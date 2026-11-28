import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import App from '@/app/App';
import { USE_MOCKS } from '@/lib/constants';
import '@/styles/globals.css';

async function boot() {
  // Mock mode runs the whole SPA against an in-browser API (MSW). The dynamic import is dead code in a normal
  // build (the flag is replaced at build time), so mocks never ship to production.
  if (USE_MOCKS) {
    const { startMockApi } = await import('@/test/mocks/browser');
    await startMockApi();
  }
  const root = document.getElementById('root');
  if (!root) throw new Error('Missing #root element');
  createRoot(root).render(
    <StrictMode>
      <App />
    </StrictMode>,
  );
}

void boot();
