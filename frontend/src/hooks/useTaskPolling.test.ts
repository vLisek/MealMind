import { act, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useTaskPolling } from './useTaskPolling';
import * as apiClient from '../services/apiClient';

vi.mock('../services/apiClient', () => ({
  createTask: vi.fn(),
  getTask: vi.fn(),
}));

afterEach(() => {
  vi.clearAllMocks();
  vi.useRealTimers();
});

describe('useTaskPolling', () => {
  it('goes through submitting -> polling -> succeeded for a task that finishes on the first poll', async () => {
    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: true,
      data: { id: 'abc-123', status: 'queued' },
    });
    vi.mocked(apiClient.getTask).mockResolvedValue({
      ok: true,
      data: {
        id: 'abc-123',
        status: 'succeeded',
        result: { message: 'Hello' },
        error: null,
        attempts: 1,
        created_at: '2026-12-03T12:00:00.000Z',
        updated_at: '2026-12-03T12:00:01.000Z',
        started_at: '2026-12-03T12:00:00.500Z',
        finished_at: '2026-12-03T12:00:01.000Z',
      },
    });

    const { result } = renderHook(() => useTaskPolling());

    await act(async () => {
      await result.current.start('Hello');
    });

    await waitFor(() => {
      expect(result.current.state.phase).toBe('succeeded');
    });

    expect(apiClient.createTask).toHaveBeenCalledWith('Hello', expect.anything());
    expect(apiClient.getTask).toHaveBeenCalledWith('abc-123', expect.anything());
  });

  it('transitions to failed with the task error when the task fails', async () => {
    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: true,
      data: { id: 'abc-123', status: 'queued' },
    });
    vi.mocked(apiClient.getTask).mockResolvedValue({
      ok: true,
      data: {
        id: 'abc-123',
        status: 'failed',
        result: null,
        error: { code: 'upstream_unavailable', message: 'The Python service is unavailable.' },
        attempts: 3,
        created_at: '2026-12-03T12:00:00.000Z',
        updated_at: '2026-12-03T12:00:05.000Z',
        started_at: '2026-12-03T12:00:00.500Z',
        finished_at: '2026-12-03T12:00:05.000Z',
      },
    });

    const { result } = renderHook(() => useTaskPolling());

    await act(async () => {
      await result.current.start('Hello');
    });

    await waitFor(() => {
      expect(result.current.state.phase).toBe('failed');
    });

    if (result.current.state.phase === 'failed') {
      expect(result.current.state.task.error?.code).toBe('upstream_unavailable');
    }
  });

  it('surfaces an api client error from createTask without polling', async () => {
    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: false,
      error: { kind: 'network_error', message: 'Failed to fetch' },
    });

    const { result } = renderHook(() => useTaskPolling());

    await act(async () => {
      await result.current.start('Hello');
    });

    expect(result.current.state).toEqual({
      phase: 'error',
      error: { kind: 'network_error', message: 'Failed to fetch' },
    });
    expect(apiClient.getTask).not.toHaveBeenCalled();
  });

  it('stops polling and resets to idle when cancelled', async () => {
    vi.mocked(apiClient.createTask).mockResolvedValue({
      ok: true,
      data: { id: 'abc-123', status: 'queued' },
    });
    vi.mocked(apiClient.getTask).mockResolvedValue({
      ok: true,
      data: {
        id: 'abc-123',
        status: 'running',
        result: null,
        error: null,
        attempts: 1,
        created_at: '2026-12-03T12:00:00.000Z',
        updated_at: '2026-12-03T12:00:01.000Z',
        started_at: '2026-12-03T12:00:00.500Z',
        finished_at: null,
      },
    });

    const { result } = renderHook(() => useTaskPolling());

    await act(async () => {
      await result.current.start('Hello');
    });

    await waitFor(() => {
      expect(result.current.state.phase).toBe('polling');
    });

    act(() => {
      result.current.cancel();
    });

    expect(result.current.state).toEqual({ phase: 'idle' });
  });
});
