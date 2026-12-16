/** What the catalog pages pass to each other through the router. */
export interface CatalogRouteState {
  /** Query string of the list, so "back" keeps the filters. */
  listSearch?: string;
  /** Result of the operation that led to this page. */
  notice?: string;
}

export function readRouteState(state: unknown): { listSearch: string; notice: string | null } {
  const { listSearch, notice } = (state ?? {}) as CatalogRouteState;

  return {
    listSearch: typeof listSearch === 'string' && listSearch.startsWith('?') ? listSearch : '',
    notice: typeof notice === 'string' ? notice : null,
  };
}
