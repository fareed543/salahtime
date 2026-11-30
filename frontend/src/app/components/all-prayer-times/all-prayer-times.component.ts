import { ActivatedRoute } from '@angular/router';
import { KeyValue } from '@angular/common';
import { Component, NgZone, OnDestroy, OnInit } from '@angular/core';
import { delay, filter, firstValueFrom, Subscription } from 'rxjs';
import { Capacitor } from '@capacitor/core';
import { getSalahDetail, isFriday, SalahKey, SalahLocationSelection, SalahSettings, SalahTime } from 'src/app/models/salah.model';
import { defaultPrayerLocation, isSameDay } from 'src/app/utils/default-prayer-location';
import { CityPrayerSeoService } from 'src/app/services/city-prayer-seo.service';
import { DialogService } from 'src/app/services/dialog.service';
import { LocationService } from 'src/app/services/location.service';
import { NotificationService, SalahReminderPreference } from 'src/app/services/notification.service';
import { SettingsService } from 'src/app/services/settings.service';
import { AppTranslateService } from 'src/app/services/translate.service';
import { WaqtService } from 'src/app/services/waqt.service';
import { MatDialog } from '@angular/material/dialog';
import { SettingsDialogComponent, SETTINGS_DIALOG_CONFIG } from 'src/app/shared/dialogs/settings-dialog/settings-dialog.component';
import { AzanReminderDialogComponent } from 'src/app/shared/azan-reminder-dialog/azan-reminder-dialog.component';
import { locationOffsetHours } from '../../utils/location-timezone';
import { HijriCalendarService } from '../../services/hijri-calendar.service';

@Component({
  selector: 'app-all-prayer-times',
  templateUrl: './all-prayer-times.component.html',
  styleUrls: ['./all-prayer-times.component.scss']
})
export class AllPrayerTimesComponent implements OnInit, OnDestroy {
  /** CR-032 app: prayer times screen per prototype s-times. */
  readonly isNativeApp = Capacitor.isNativePlatform();
  /** CR-006: default city shown on the website while no location is saved. */
  fallbackLocation: SalahLocationSelection | null = null;
  readonly farzPrayerOrder: SalahKey[] = ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha'];
  readonly otherPrayerOrder: SalahKey[] = ['tahajjud', 'sahri', 'tulu', 'ishraq', 'chast', 'zawal', 'gurub', 'iftar', 'awabin'];
  readonly salahNameKeys: Partial<Record<SalahKey, string>> = {
    sahri: 'SAHRI',
    fajr: 'FAJR',
    tulu: 'DASHBOARD.SALAH_NAMES.TULU',
    ishraq: 'ISHRAQ',
    chast: 'CHAST',
    zawal: 'ZAWAL',
    dhuhr: 'DHUHR',
    asr: 'ASR',
    gurub: 'DASHBOARD.SALAH_NAMES.GURUB',
    iftar: 'IFTAR',
    maghrib: 'MAGHRIB',
    awabin: 'AWABIN',
    isha: 'ISHA',
    tahajjud: 'TAHAJJUD'
  };

  salahTimeList: Record<SalahKey, SalahTime> = {} as any;
  activeDate = new Date();
  loading = true;
  errorMessage: string | null = null;
  settings: SalahSettings | null = null;
  reminderPreferences: Partial<Record<SalahKey, SalahReminderPreference>> = {};

  private lastLocation: { lat: number; lng: number } | null = null;
  private isCalculated = false;
  private subs = new Subscription();
  private settingsListenerInitialized = false;

  constructor(
    private readonly hijriCalendarService: HijriCalendarService,
    private readonly route: ActivatedRoute,
    private readonly waqtService: WaqtService,
    private readonly ngZone: NgZone,
    private readonly dialogService: DialogService,
    private readonly matDialog: MatDialog,
    private readonly settingsService: SettingsService,
    private readonly locationService: LocationService,
    private readonly notificationService: NotificationService,
    private readonly i18n: AppTranslateService,
    private readonly citySeo: CityPrayerSeoService
  ) {}

  originalOrder = (
    a: KeyValue<SalahKey, SalahTime>,
    b: KeyValue<SalahKey, SalahTime>
  ): number => {
    const order: SalahKey[] = [
      'tahajjud', 'sahri', 'fajr', 'tulu', 'ishraq', 'chast', 'zawal',
      'dhuhr', 'asr', 'gurub', 'iftar', 'maghrib',
      'awabin', 'isha'
    ];
    return order.indexOf(a.key) - order.indexOf(b.key);
  };

  get farzPrayerCards(): Array<KeyValue<SalahKey, SalahTime>> {
    return this.toPrayerCards(this.farzPrayerOrder);
  }

  get otherPrayerCards(): Array<KeyValue<SalahKey, SalahTime>> {
    return this.toPrayerCards(this.otherPrayerOrder);
  }

  ngOnInit(): void {
    this.hijriCalendarService.loadAdjustments().subscribe();
    this.loadReminderPreferences();
    this.subs.add(this.route.paramMap.subscribe(() => {
      void this.loadRouteLocation();
    }));
  }

  private async loadRouteLocation(): Promise<void> {
    const slug = this.route.snapshot.paramMap.get('city');
    const country = this.route.snapshot.paramMap.get('country');
    if (slug) {
      const normalize = (value: string) => value.toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '');
      const matches = (city: any) => normalize(city.city) === slug && (!country || normalize(city.country ?? '') === country);
      const cities = await firstValueFrom(this.locationService.getOfflineLocationsList());
      let city = cities.find(matches);
      if (!city && this.locationService.hasInternetConnection()) {
        try { city = (await firstValueFrom(this.locationService.searchPublicCities(slug.replace(/-/g, ' '), 20))).find(matches); } catch { /* Keep selected location when offline. */ }
      }
      if (this.subs.closed || this.route.snapshot.paramMap.get('city') !== slug
        || this.route.snapshot.paramMap.get('country') !== country) return;
      if (city) this.settingsService.updateSettings({ ...this.settingsService.getCurrentSettings(), locationMode: 'manual', location: { source: 'manual', city }, city });
    }
    if (this.settingsService.getCurrentSettings()?.location?.source === 'manual') {
      this.listenToSettings();
    } else {
      await this.requestLocationFirst();
    }
  }

  ngOnDestroy(): void {
    this.subs.unsubscribe();
    this.citySeo.clear();
  }

  private async requestLocationFirst(): Promise<void> {
    // Show times for the saved location straight away; the refresh below runs in the background.
    // CR-006: the website shows a default city meanwhile; the app still waits for the location.
    if (this.settingsService.getCurrentSettings()?.location || !Capacitor.isNativePlatform()) {
      this.ngZone.run(() => {
        this.listenToSettings();
      });
    }

    try {
      await this.useCurrentLocation();
    } finally {
      this.ngZone.run(() => {
        this.listenToSettings();
      });
    }
  }

  async useCurrentLocation(): Promise<void> {
    try {
      // Reuses a recent fix and only writes settings when the location really changed,
      // so opening this screen no longer re-fetches GPS or recalculates for nothing.
      await this.locationService.refreshAutoLocationIntoSettings();
    } catch (err) {
      console.warn(this.i18n.translateWithParams('DASHBOARD.ERRORS.LOCATION_ACCESS_FAILED', {}), err);
    } finally {
      this.listenToSettings();
      this.loading = false;
    }
  }

  private listenToSettings(): void {
    if (this.settingsListenerInitialized) {
      return;
    }

    this.settingsListenerInitialized = true;
    const sub = this.settingsService.settings$
      .pipe(
        filter(settings => !!settings),
        delay(0)
      )
      .subscribe(settings => {
        if (!settings) {
          return;
        }

        this.settings = settings;
        this.citySeo.update(settings.location?.source === 'manual' ? settings.location.city : undefined);
        this.getLocationAndTimes();
      });

    this.subs.add(sub);
  }

  async getLocationAndTimes(showLoader = true): Promise<void> {
    if (showLoader) {
      this.loading = true;
    }
    this.errorMessage = null;
    this.isCalculated = false;

    try {
      this.fallbackLocation = !this.settings?.location && !Capacitor.isNativePlatform()
        ? defaultPrayerLocation(await firstValueFrom(this.locationService.getOfflineLocationsList()))
        : null;
      const location = this.settings?.location ?? this.fallbackLocation;
      if (!location) {
        throw new Error(this.i18n.translateWithParams('DASHBOARD.ERRORS.LOCATION_NOT_SET', {}));
      }

      const lat = location.city.coordinates.latitude;
      const lng = location.city.coordinates.longitude;

      this.ngZone.run(() => {
        this.lastLocation = { lat, lng };
        this.recalculateIfReady(showLoader);
      });
    } catch {
      this.ngZone.run(() => {
        if (showLoader) {
          this.loading = false;
        }
        this.errorMessage = this.i18n.translateWithParams('DASHBOARD.ERRORS.LOCATION_REQUIRED', {});
      });
    }
  }

  private recalculateIfReady(showLoader = true): void {
    if (!this.lastLocation || !this.settings || this.isCalculated) {
      return;
    }

    this.isCalculated = true;

    setTimeout(() => {
      this.computeSalahTimes(this.lastLocation!.lat, this.lastLocation!.lng, showLoader);
    });
  }

  private computeSalahTimes(lat: number, lng: number, showLoader = true): void {
    try {
      const tzOffset = locationOffsetHours(this.settings?.location ?? this.fallbackLocation, this.activeDate);
      const date = new Date(this.activeDate);

      const times = this.waqtService.getTimes(
        date,
        lat,
        lng,
        tzOffset,
        this.settings!.calculationMethod ?? 'karachi',
        this.settings!.madhab ?? 'Hanafi',
        {
          sahriOffset: this.settings!.sahriOffset,
          fajrOffset: this.settings!.fajrOffset,
          dhuhrOffset: this.settings!.dhuhrOffset,
          asrOffset: this.settings!.asrOffset,
          iftarOffset: this.settings!.iftarOffset,
          maghribOffset: this.settings!.maghribOffset,
          ishaOffset: this.settings!.ishaOffset
        }
      );

      const parsed: Record<SalahKey, SalahTime> = {} as any;
      (Object.keys(times) as SalahKey[]).forEach(key => {
        parsed[key] = {
          start: new Date(times[key].start),
          end: new Date(times[key].end),
          type: times[key].type,
          icon: times[key].icon,
          color: times[key].color
        };
      });

      this.ngZone.run(() => {
        this.salahTimeList = parsed;
        if (showLoader) {
          this.loading = false;
        }
        if (isSameDay(this.activeDate, new Date())) {
          this.citySeo.setTimes(parsed);
        }
      });
    } catch {
      this.ngZone.run(() => {
        if (showLoader) {
          this.loading = false;
        }
        this.errorMessage = this.i18n.translateWithParams('DASHBOARD.ERRORS.FAILED_TO_CALCULATE', {});
      });
    }
  }

  get formattedGregorianDate(): string {
    return this.i18n.formatDate(this.activeDate, {
      weekday: 'long',
      day: 'numeric',
      month: 'long'
    });
  }

  get formattedHijriDate(): string {
    const parts = this.getHijriDateParts(this.activeDate);
    return this.i18n.formatHijriDate(parts);
  }

  shiftActiveDate(days: number): void {
    const next = new Date(this.activeDate);
    next.setDate(next.getDate() + days);
    this.activeDate = next;
    this.getLocationAndTimes(false);
  }

  openSettingsDialog(): void {
    this.matDialog.open(SettingsDialogComponent, SETTINGS_DIALOG_CONFIG);
  }

  openReminderDefaultsDialog(): void {
    const preference = this.notificationService.getGlobalReminderPreference();
    const dialogRef = this.matDialog.open(AzanReminderDialogComponent, {
      autoFocus: false,
      panelClass: 'azan-reminder-dialog-panel',
      data: {
        selectedAzanId: preference.sound === 'azan' ? (preference.azanId ?? 'default') : 'default',
        salahName: this.i18n.translateWithParams('DASHBOARD.REMINDER.DEFAULT_TITLE', {})
      }
    });

    dialogRef.afterClosed().subscribe(async (result) => {
      if (!result?.azanId) {
        return;
      }

      this.notificationService.setGlobalReminderPreference({
        sound: result.azanId === 'default' ? 'default' : 'azan',
        azanId: result.azanId
      });
      await this.notificationService.applyGlobalReminderPreferenceToEnabledRemindersAndSync();
      this.loadReminderPreferences();
    });
  }

  canShowSalahDetail(key: SalahKey): boolean {
    return !!getSalahDetail(key, this.activeDate);
  }

  openSalahDetail(key: SalahKey): void {
    const salahTime = this.salahTimeList[key];
    if (!salahTime || !this.canShowSalahDetail(key)) {
      return;
    }

    this.dialogService.openSalahDetail(key, salahTime);
  }

  getSalahDisplayName(key: SalahKey): string {
    if (key === 'dhuhr' && isFriday(this.activeDate)) {
      return this.i18n.translateWithParams('JUMUAH', {});
    }

    const translationKey = this.salahNameKeys[key];
    return translationKey ? this.i18n.translateWithParams(translationKey, {}) : key;
  }

  canShowReminder(key: SalahKey): boolean {
    return this.salahTimeList[key]?.type !== 'makruh';
  }

  isReminderEnabled(key: SalahKey): boolean {
    return !!this.reminderPreferences[key]?.enabled;
  }

  getReminderSoundLabel(key: SalahKey): string {
    const preference = this.reminderPreferences[key];
    if (preference?.sound === 'default') {
      return this.i18n.translateWithParams('DASHBOARD.REMINDER.SOUNDS.DEFAULT', {});
    }

    if (preference?.azanId) {
      return preference.azanId
        .split('-')
        .map(part => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
    }

    return this.i18n.translateWithParams('DASHBOARD.REMINDER.SOUNDS.AZAN', {});
  }

  async onReminderIconClick(key: SalahKey): Promise<void> {
    if (this.isReminderEnabled(key)) {
      await this.disableReminder(key);
      return;
    }

    const preference = this.notificationService.getGlobalReminderPreference();
    const enabled = await this.notificationService.enableReminderAndSync(key, {
      ...preference,
      enabled: true
    });

    if (enabled) {
      this.loadReminderPreferences();
    }
  }

  formatPrayerTime(date: Date): string {
    return this.i18n.formatPrayerTime(date, (this.settings?.timeFormat ?? '12h') !== '24h');
  }

  private loadReminderPreferences(): void {
    this.reminderPreferences = this.notificationService.getReminderPreferences();
  }

  private async disableReminder(key: SalahKey): Promise<void> {
    const current = this.notificationService.getReminderPreference(key);
    this.notificationService.setReminderPreference(key, {
      ...current,
      enabled: false
    });
    this.loadReminderPreferences();
    await this.notificationService.syncSalahNotifications();
  }

  /** Country-adjusted Hijri date (moon sighting differs by country), shared with the calendar. */
  private getHijriDateParts(date: Date): { day: number; month: number; year: number } {
    const parts = this.hijriCalendarService.getHijriParts(date);
    return { day: Number(parts.day), month: parts.monthIndex, year: parts.year };
  }

  private toPrayerCards(order: SalahKey[]): Array<KeyValue<SalahKey, SalahTime>> {
    return order
      .filter(key => !!this.salahTimeList[key])
      .map(key => ({
        key,
        value: this.salahTimeList[key]
      }));
  }
}
