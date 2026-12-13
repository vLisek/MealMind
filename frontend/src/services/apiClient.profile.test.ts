import { afterEach, describe, expect, it, vi } from 'vitest';
import type { AuthUser, UserProfile } from '../types/api';
import { configureApiAuth, getProfile, resetApiAuth, updateProfile } from './apiClient';

const SAMPLE_USER: AuthUser = {
  id: 5,
  name: 'Jan Kowalski',
  email: 'jan@example.com',
  role: 'user',
  two_factor_enabled: false,
};

const EMPTY_PROFILE: UserProfile = {
  diet_type: null,
  allergies: [],
  intolerances: [],
  food_preferences: [],
  food_restrictions: [],
  nutrition_goal: null,
  daily_calorie_target: null,
  protein_target_g: null,
  carbohydrate_target_g: null,
  fat_target_g: null,
  created_at: '2026-12-13T10:00:00Z',
  updated_at: '2026-12-13T10:00:00Z',
};

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

afterEach(() => {
  resetApiAuth();
  vi.restoreAllMocks();
});

describe('apiClient profile endpoints', () => {
  it('fetches profile with Bearer JWT and parses empty nullable fields and empty collections', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(jsonResponse({ data: { user: SAMPLE_USER, profile: EMPTY_PROFILE } }));

    configureApiAuth({
      getAccessToken: () => 'profile-jwt-1',
      refreshAccessToken: vi.fn(),
    });

    const result = await getProfile();

    expect(result).toEqual({
      ok: true,
      data: {
        user: SAMPLE_USER,
        profile: EMPTY_PROFILE,
      },
    });

    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toMatch(/\/profile$/);
    expect(init.method).toBe('GET');
    expect(init.headers).toMatchObject({
      Accept: 'application/json',
      Authorization: 'Bearer profile-jwt-1',
    });
  });

  it('sends PATCH /profile with Bearer JWT, preserves null, 0 and [] in JSON body, and parses updated payload', async () => {
    const updatedProfile: UserProfile = {
      ...EMPTY_PROFILE,
      diet_type: null,
      allergies: [],
      food_preferences: ['spicy'],
      daily_calorie_target: 2200,
      protein_target_g: 0,
      carbohydrate_target_g: 250.5,
      fat_target_g: null,
    };

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      jsonResponse({
        data: {
          user: { ...SAMPLE_USER, name: 'Jan Nowak' },
          profile: updatedProfile,
        },
      }),
    );

    configureApiAuth({
      getAccessToken: () => 'profile-jwt-2',
      refreshAccessToken: vi.fn(),
    });

    const result = await updateProfile({
      name: 'Jan Nowak',
      diet_type: null,
      allergies: [],
      food_preferences: ['spicy'],
      daily_calorie_target: 2200,
      protein_target_g: 0,
      fat_target_g: null,
    });

    expect(result.ok).toBe(true);
    if (result.ok) {
      expect(result.data.user.name).toBe('Jan Nowak');
      expect(result.data.profile.protein_target_g).toBe(0);
      expect(result.data.profile.carbohydrate_target_g).toBe(250.5);
    }

    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toMatch(/\/profile$/);
    expect(init.method).toBe('PATCH');
    expect(init.headers).toMatchObject({
      Accept: 'application/json',
      'Content-Type': 'application/json',
      Authorization: 'Bearer profile-jwt-2',
    });
    expect(JSON.parse(String(init.body))).toEqual({
      name: 'Jan Nowak',
      diet_type: null,
      allergies: [],
      food_preferences: ['spicy'],
      daily_calorie_target: 2200,
      protein_target_g: 0,
      fat_target_g: null,
    });
  });

  it('rejects malformed profile payload shapes as invalid_response', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      jsonResponse({
        data: {
          user: SAMPLE_USER,
          profile: {
            ...EMPTY_PROFILE,
            diet_type: 'keto',
          },
        },
      }),
    );

    configureApiAuth({
      getAccessToken: () => 'profile-jwt-3',
      refreshAccessToken: vi.fn(),
    });

    const result = await getProfile();
    expect(result.ok).toBe(false);
    if (!result.ok) {
      expect(result.error.kind).toBe('invalid_response');
    }
  });
});
