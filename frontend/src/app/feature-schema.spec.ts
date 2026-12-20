import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
  COVER_TYPES,
  SAMPLE_VALUES,
  SOIL_TYPES,
  TERRAIN_FEATURES,
  WILDERNESS_AREAS,
  validateFeatures,
} from './feature-schema.ts';

describe('Covertype feature schema', () => {
  it('defines all 54 predictors and 7 cover classes', () => {
    assert.equal(TERRAIN_FEATURES.length, 10);
    assert.equal(WILDERNESS_AREAS.length, 4);
    assert.equal(SOIL_TYPES.length, 40);
    assert.equal(Object.keys(SAMPLE_VALUES).length, 54);
    assert.equal(Object.keys(COVER_TYPES).length, 7);
  });

  it('accepts the default public sample row', () => {
    assert.deepEqual(validateFeatures(SAMPLE_VALUES), []);
  });

  it('rejects out-of-range elevation and missing soil selection', () => {
    const bad = { ...SAMPLE_VALUES, Elevation: 9999, Soil_Type_29: 0 };
    const errors = validateFeatures(bad);
    assert.ok(errors.some((e) => e.includes('Elevation')));
    assert.ok(errors.some((e) => e.toLowerCase().includes('soil')));
  });
});
