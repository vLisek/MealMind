import { useEffect } from 'react';

/** A new catalog page starts at its top, where the heading and the result of an action are. */
export function useScrollToTop() {
  useEffect(() => {
    document.documentElement.scrollTop = 0;
  }, []);
}
