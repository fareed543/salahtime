// CR-032 easy setup: language → location (+ confirm times and madhab) → notifications → exact alarms.
export type OnboardingStep =
  | 'language'
  | 'location'
  | 'search'
  | 'confirm-location'
  | 'notifications'
  | 'exact';

export type OnboardingLocationSelection =
  | { source: 'manual'; city: any }
  | { source: 'auto'; city: any };

export interface OnboardingPrayerTime {
  key: string;
  labelKey: string;
  time: string;
}
