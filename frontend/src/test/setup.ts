import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach } from 'vitest';

function createDefaultTestWebLocks() {
  const queues = new Map<string, Promise<void>>();

  return {
    request: async <T>(name: string, callback: () => Promise<T> | T): Promise<T> => {
      const previous = queues.get(name) ?? Promise.resolve();
      let release!: () => void;
      const current = new Promise<void>((resolve) => {
        release = resolve;
      });
      const chained = previous.then(() => current);
      queues.set(name, chained);

      await previous;

      try {
        return await callback();
      } finally {
        release();
        if (queues.get(name) === chained) {
          queues.delete(name);
        }
      }
    },
  };
}

function installDefaultTestWebLocks() {
  Object.defineProperty(navigator, 'locks', {
    writable: true,
    configurable: true,
    value: createDefaultTestWebLocks(),
  });
}

installDefaultTestWebLocks();

afterEach(() => {
  cleanup();
  installDefaultTestWebLocks();
});
