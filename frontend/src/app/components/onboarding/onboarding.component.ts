import { DOCUMENT } from '@angular/common';
import { Component, EventEmitter, Inject, OnDestroy, OnInit, Output, ViewEncapsulation } from '@angular/core';
import { AppTranslateService } from 'src/app/services/translate.service';
import { LocalStorageService } from 'src/app/services/local-storage.service';
import { LocationService } from 'src/app/services/location.service';
import { SettingsService } from 'src/app/services/settings.service';
import { WaqtService } from 'src/app/services/waqt.service';
import { ReminderPermissionsService } from 'src/app/services/reminder-permissions.service';
import { locationOffsetHours } from 'src/app/utils/location-timezone';
import { OnboardingLocationSelection, OnboardingPrayerTime, OnboardingStep } from './onboarding.models';
import { Subscription } from 'rxjs';

/** 12-hour clock as on the prototype, e.g. 05:12 AM. */
function formatClock(date: Date): string {
  const hours = date.getHours() % 12 || 12;
  const minutes = String(date.getMinutes()).padStart(2, '0');
  return `${String(hours).padStart(2, '0')}:${minutes} ${date.getHours() < 12 ? 'AM' : 'PM'}`;
}

const CONFIRM_TIMES: { key: string; labelKey: string }[] = [
  { key: 'fajr', labelKey: 'FAJR' },
  { key: 'dhuhr', labelKey: 'DHUHR' },
  { key: 'asr', labelKey: 'ASR' },
  { key: 'maghrib', labelKey: 'MAGHRIB' },
  { key: 'isha', labelKey: 'ISHA' }
];

@Component({
  selector: 'app-onboarding',
  templateUrl: './onboarding.component.html',
  styleUrls: ['./onboarding.component.scss', './onboarding-native.scss'],
  encapsulation: ViewEncapsulation.None
})
export class OnboardingComponent implements OnInit, OnDestroy {
  @Output() completed = new EventEmitter<void>();

  readonly onboardingFlagKey = 'mobile_onboarding_completed';

  step: OnboardingStep = 'language';
  searchQuery = '';
  filteredLocations: any[] = [];
  allLocations: any[] = [];
  selectedLocation: OnboardingLocationSelection | null = null;
  selectedCoords: { lat: number; lng: number } | null = null;
  selectedMadhab = 'Hanafi';
  /** CR-032 confirm step: today's five times for the chosen city and madhab. */
  todayTimes: OnboardingPrayerTime[] = [];
  isLoadingLocation = false;
  locationOff = false;
  private locationSearchSub?: Subscription;

  constructor(
    @Inject(DOCUMENT) private document: Document,
    private i18n: AppTranslateService,
    private settingsService: SettingsService,
    private locationService: LocationService,
    private localStorageService: LocalStorageService,
    private waqtService: WaqtService,
    private permissions: ReminderPermissionsService
  ) {}

  ngOnInit(): void {
    // body reserves space for the bottom nav, which setup does not show.
    this.document.body.style.paddingBottom = '0px';

    if (!this.locationService.hasInternetConnection()) {
      this.locationService.getOfflineLocationsList().subscribe((locations) => {
        this.allLocations = locations ?? [];
      });
    }

    const current = this.settingsService.getCurrentSettings();
    this.selectedMadhab = current?.madhab ?? 'Hanafi';

    // Ignore the shipped default location during first-run onboarding.
    this.settingsService.updateSettings({
      ...current,
      location: null,
      city: null,
      enableNotifications: false
    });
  }

  ngOnDestroy(): void {
    this.document.body.style.paddingBottom = '';
  }

  nextFromLanguage(): void {
    this.step = 'location';
  }

  async useCurrentLocation(): Promise<void> {
    if (!this.locationService.hasInternetConnection()) {
      this.openManualSearch();
      return;
    }

    this.isLoadingLocation = true;
    this.locationOff = false;

    try {
      const resolved = await this.locationService.resolveEffectiveLocation(true);
      this.selectedLocation = resolved.selection;
      this.selectedCoords = { lat: resolved.snapshot.currentLat, lng: resolved.snapshot.currentLon };
      this.persistLocationSelection();
      this.refreshTodayTimes();
      this.step = 'confirm-location';
    } catch (error) {
      console.warn('Unable to access location during onboarding', error);
      this.locationOff = true;
    } finally {
      this.isLoadingLocation = false;
    }
  }

  openManualSearch(): void {
    this.searchQuery = '';
    if (!this.locationService.hasInternetConnection()) {
      this.filteredLocations = this.allLocations.slice(0, 20);
    } else {
      this.filteredLocations = [];
    }
    this.step = 'search';
  }

  onSearchChange(query: string): void {
    this.searchQuery = query;
    const normalized = query.trim().toLowerCase();

    if (!this.locationService.hasInternetConnection()) {
      if (!normalized.length) {
        this.filteredLocations = this.allLocations.slice(0, 20);
        return;
      }

      this.filteredLocations = this.allLocations
        .filter((location) =>
          `${location.city} ${location.country}`.toLowerCase().includes(normalized)
        )
        .slice(0, 20);
      return;
    }

    if (normalized.length < 2) {
      this.filteredLocations = [];
      return;
    }

    this.locationSearchSub?.unsubscribe();
    this.locationSearchSub = this.locationService.searchPublicCities(normalized, 20).subscribe({
      next: (locations) => {
        this.filteredLocations = locations ?? [];
      },
      error: () => {
        this.filteredLocations = [];
      }
    });
  }

  selectManualLocation(location: any): void {
    this.selectedLocation = {
      source: 'manual',
      city: location
    };
    const coordinates = location?.coordinates;
    this.selectedCoords = coordinates
      ? { lat: coordinates.latitude, lng: coordinates.longitude }
      : null;
    this.persistLocationSelection();
    this.refreshTodayTimes();
    this.step = 'confirm-location';
  }

  changeLocation(): void {
    this.step = 'location';
  }

  /** Confirm step: the person picks the madhab here; today's times update at once. */
  selectMadhab(madhab: string): void {
    this.selectedMadhab = madhab;
    this.refreshTodayTimes();
  }

  continueAfterLocation(): void {
    this.step = 'notifications';
  }

  /** Notifications step done: the guided exact-alarm step only when Android still needs it. */
  async afterNotifications(notificationsGranted: boolean): Promise<void> {
    const current = this.settingsService.getCurrentSettings();
    this.settingsService.updateSettings({
      ...current,
      enableNotifications: notificationsGranted
    });

    const status = await this.permissions.getStatus();
    const needsExact = this.permissions.applicableKeys.includes('exactAlarms') && !status.exactAlarms;
    if (needsExact) {
      this.step = 'exact';
      return;
    }

    this.finish();
  }

  finish(): void {
    const current = this.settingsService.getCurrentSettings();

    this.settingsService.updateSettings({
      ...current,
      madhab: this.selectedMadhab,
      // A madhab changed here is the user's own choice (kept when they later move country).
      methodChosen: current.methodChosen || this.selectedMadhab !== current.madhab
    });

    this.localStorageService.setItem(this.onboardingFlagKey, true);
    this.completed.emit();
  }

  private persistLocationSelection(): void {
    const current = this.settingsService.getCurrentSettings();
    this.settingsService.updateSettings({
      ...current,
      location: this.selectedLocation,
      city: this.selectedLocation?.city ?? null,
      locationMode: this.selectedLocation?.source === 'manual' ? 'manual' : 'auto'
    });
  }

  /** Today's five times for the chosen city, with the chosen madhab (same calculation as Home). */
  private refreshTodayTimes(): void {
    this.todayTimes = [];
    if (!this.selectedCoords) {
      return;
    }

    const settings = this.settingsService.getCurrentSettings();
    const now = new Date();
    const times = this.waqtService.getTimes(
      now,
      this.selectedCoords.lat,
      this.selectedCoords.lng,
      locationOffsetHours(settings.location, now),
      settings.calculationMethod ?? 'karachi',
      this.selectedMadhab,
      {
        sahriOffset: settings.sahriOffset,
        fajrOffset: settings.fajrOffset,
        dhuhrOffset: settings.dhuhrOffset,
        asrOffset: settings.asrOffset,
        iftarOffset: settings.iftarOffset,
        maghribOffset: settings.maghribOffset,
        ishaOffset: settings.ishaOffset
      }
    );

    this.todayTimes = CONFIRM_TIMES.map(({ key, labelKey }) => ({
      key,
      labelKey,
      time: formatClock(new Date(times[key as keyof typeof times].start))
    }));
  }
}
