export interface NumericFeature {
  name: string;
  label: string;
  unit: string;
  min: number;
  max: number;
  step: number;
}

export const TERRAIN_FEATURES: NumericFeature[] = [
  { name: 'Elevation', label: 'Elevation', unit: 'm', min: 1859, max: 3858, step: 1 },
  { name: 'Aspect', label: 'Aspect', unit: 'deg', min: 0, max: 360, step: 1 },
  { name: 'Slope', label: 'Slope', unit: 'deg', min: 0, max: 66, step: 1 },
  { name: 'Horizontal_Distance_To_Hydrology', label: 'Horiz. distance to water', unit: 'm', min: 0, max: 1397, step: 1 },
  { name: 'Vertical_Distance_To_Hydrology', label: 'Vert. distance to water', unit: 'm', min: -173, max: 601, step: 1 },
  { name: 'Horizontal_Distance_To_Roadways', label: 'Distance to roadways', unit: 'm', min: 0, max: 7117, step: 1 },
  { name: 'Hillshade_9am', label: 'Hillshade · 9 am', unit: 'idx', min: 0, max: 255, step: 1 },
  { name: 'Hillshade_Noon', label: 'Hillshade · noon', unit: 'idx', min: 0, max: 255, step: 1 },
  { name: 'Hillshade_3pm', label: 'Hillshade · 3 pm', unit: 'idx', min: 0, max: 255, step: 1 },
  { name: 'Horizontal_Distance_To_Fire_Points', label: 'Distance to fire points', unit: 'm', min: 0, max: 7173, step: 1 },
];

export const WILDERNESS_AREAS = [
  { key: 'Wilderness_Area_1', label: '01 · Rawah Wilderness' },
  { key: 'Wilderness_Area_2', label: '02 · Neota Wilderness' },
  { key: 'Wilderness_Area_3', label: '03 · Comanche Peak' },
  { key: 'Wilderness_Area_4', label: '04 · Cache la Poudre' },
];

export const SOIL_TYPES = Array.from({ length: 40 }, (_, index) => ({
  key: `Soil_Type_${index + 1}`,
  label: `Soil type ${String(index + 1).padStart(2, '0')}`,
}));

export const COVER_TYPES: Record<number, string> = {
  1: 'Spruce / fir',
  2: 'Lodgepole pine',
  3: 'Ponderosa pine',
  4: 'Cottonwood / willow',
  5: 'Aspen',
  6: 'Douglas-fir',
  7: 'Krummholz',
};

export const SAMPLE_VALUES: Record<string, number> = {
  Elevation: 2596,
  Aspect: 51,
  Slope: 3,
  Horizontal_Distance_To_Hydrology: 258,
  Vertical_Distance_To_Hydrology: 0,
  Horizontal_Distance_To_Roadways: 510,
  Hillshade_9am: 221,
  Hillshade_Noon: 232,
  Hillshade_3pm: 148,
  Horizontal_Distance_To_Fire_Points: 6279,
  ...Object.fromEntries(WILDERNESS_AREAS.map((area, index) => [area.key, Number(index === 0)])),
  ...Object.fromEntries(SOIL_TYPES.map((soil, index) => [soil.key, Number(index === 28)])),
};

export function validateFeatures(values: Record<string, number>): string[] {
  const errors: string[] = [];
  for (const field of TERRAIN_FEATURES) {
    const val = values[field.name];
    if (typeof val !== 'number' || Number.isNaN(val)) {
      errors.push(`${field.label} must be a valid number.`);
    } else if (val < field.min || val > field.max) {
      errors.push(`${field.label} must be between ${field.min} and ${field.max}.`);
    }
  }
  const waSum = WILDERNESS_AREAS.reduce((acc, a) => acc + (values[a.key] === 1 ? 1 : 0), 0);
  if (waSum !== 1) errors.push('Select exactly one wilderness area.');
  const soilSum = SOIL_TYPES.reduce((acc, s) => acc + (values[s.key] === 1 ? 1 : 0), 0);
  if (soilSum !== 1) errors.push('Select exactly one soil type.');
  return errors;
}
