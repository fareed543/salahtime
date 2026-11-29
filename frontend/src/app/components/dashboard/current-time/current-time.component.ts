import { Component, OnInit, OnDestroy } from '@angular/core';
import * as moment from 'moment-hijri';
import { Subscription } from 'rxjs';
import { SettingsService } from 'src/app/services/settings.service';
import { AppTranslateService } from 'src/app/services/translate.service';
import { WaqtService } from 'src/app/services/waqt.service';
import { LocationService } from 'src/app/services/location.service';

import { SalahKey, SalahSettings, SalahTime } from 'src/app/models/salah.model';
import { locationNow, locationOffsetHours } from '../../../utils/location-timezone';

const SALAH_ORDER: SalahKey[] = [
  'tahajjud',
  'sahri',
  'fajr',
  'tulu',
  'ishraq',
  'chast',
  'zawal',
  'dhuhr',
  'asr',
  'gurub',
  'maghrib',
  'awabin',
  'iftar',
  'isha'
];

@Component({
  selector: 'app-current-time',
  templateUrl: './current-time.component.html',
  styleUrls: ['./current-time.component.scss']
})
export class CurrentTimeComponent implements OnInit, OnDestroy {

  dayOfWeek = '';
  day = '';
  month = '';
  year = '';
  islamicDay = '';
  islamicDateNumber = '';
  islamicMonthName = '';
  islamicYear = '';

  currentSalah: SalahKey | null = null;
  currentSalahTime = '';
  countdown = '';
  /** CR-032 Home hero: share of the current window already passed (0–100) and the next farz prayer. */
  progress = 0;
  nextFarz: { key: SalahKey; time: string } | null = null;
  /** hh:mm:ss until the next farz starts (the hero ring: "01:12:30 to Isha"). */
  nextCountdown = '';
  private readonly farzOrder: SalahKey[] = ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha'];

  salahTimes: Record<SalahKey, SalahTime> = {} as any;
  settings!: SalahSettings;
  // private location!: { lat: number; lng: number };

  private settingsSub!: Subscription;
  private timerId!: number;

  constructor(
    private waqtService: WaqtService,
    private settingsService: SettingsService,
    private locationService: LocationService,
    private i18n: AppTranslateService
  ) {}

  async ngOnInit(): Promise<void> {
    this.updateDates();

    // this.location = await this.locationService.getLocation();
    // console.log(location);
    this.settingsSub = this.settingsService.settings$
      .subscribe(settings => {
        if (!settings) return;
        this.settings = settings;
        this.loadSalahTimes();
      });

    this.timerId = window.setInterval(() => {
      this.updateDates();
      this.updateCurrentSalah();
      this.updateCountdown();
    }, 1000);
  }

  ngOnDestroy(): void {
    this.settingsSub?.unsubscribe();
    clearInterval(this.timerId);
  }

  loadSalahTimes() {
    if (!this.settings?.location?.city?.coordinates) return;

    const tzOffset = locationOffsetHours(this.settings.location, locationNow(this.settings.location));
    const date = locationNow(this.settings?.location);

    const times = this.waqtService.getTimes(
      date,
      this.settings.location.city.coordinates.latitude,
      this.settings.location.city.coordinates.longitude,
      tzOffset,
      this.settings.calculationMethod,
      this.settings.madhab,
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

    this.salahTimes = parsed;
    this.updateCurrentSalah();
  }

  /* ---------------- CURRENT SALAH ---------------- */

  updateCurrentSalah() {
    const current = this.getCurrentSalah(this.salahTimes);

    if (!current.key || !current.start || !current.end) {
      this.currentSalah = null;
      this.currentSalahTime = '';
      return;
    }

    this.currentSalah = current.key;
    this.currentSalahTime = this.i18n.formatPrayerTimeRange(
      current.start,
      current.end,
      (this.settings?.timeFormat ?? '12h') !== '24h'
    );
  }

  /* ---------------- COUNTDOWN ---------------- */

  updateCountdown() {
    const current = this.getCurrentSalah(this.salahTimes);

    if (!current.key || !current.end) {
      this.countdown = '';
      return;
    }

    const now = locationNow(this.settings?.location).getTime();
    const diff = current.end.getTime() - now;

    if (diff <= 0) {
      this.moveToNextSalah(current.index);
      return;
    }

    const nextStart = this.updateNextFarz();
    // Ring: share of the time from the current prayer's start to the next farz that has passed.
    const span = current.start && nextStart ? nextStart - current.start.getTime() : 0;
    this.progress = span > 0 ? Math.min(100, Math.max(0, Math.round(((now - current.start!.getTime()) / span) * 100))) : 0;

    const h = Math.floor(diff / 3600000);
    const m = Math.floor((diff % 3600000) / 60000);
    const s = Math.floor((diff % 60000) / 1000);

    this.countdown = `${this.pad(h)}:${this.pad(m)}:${this.pad(s)}`;
  }

  moveToNextSalah(currentIndex: number) {
    const nextIndex = (currentIndex + 1) % SALAH_ORDER.length;
    const nextKey = SALAH_ORDER[nextIndex];
    const next = this.salahTimes[nextKey];

    if (!next) return;

    let start = new Date(next.start);
    let end = new Date(next.end);
    if (end <= start) end.setDate(end.getDate() + 1);

    this.currentSalah = nextKey;
    this.currentSalahTime = this.i18n.formatPrayerTimeRange(
      start,
      end,
      (this.settings?.timeFormat ?? '12h') !== '24h'
    );
  }

  /* ---------------- CORE LOGIC ---------------- */

  getCurrentSalah(salahTimes: Record<SalahKey, SalahTime>): {
    key: SalahKey | null;
    start: Date | null;
    end: Date | null;
    index: number;
  } {
    const now = locationNow(this.settings?.location);

    for (let i = 0; i < SALAH_ORDER.length; i++) {
      const key = SALAH_ORDER[i];
      const salah = salahTimes[key];
      if (!salah) continue;

      let start = new Date(salah.start);
      let end = new Date(salah.end);

      if (end <= start) end.setDate(end.getDate() + 1);

      if (now >= start && now < end) {
        return { key, start, end, index: i };
      }
    }

    // After midnight and before any of today's windows (e.g. 00:19 before Sahri / Fajr) we are still in last
    // night's Isha, which is not in today's list: run it from yesterday's Isha start until today's Fajr.
    const isha = salahTimes['isha'];
    const fajr = salahTimes['fajr'];
    if (isha && fajr && now < new Date(fajr.start)) {
      const start = new Date(isha.start);
      start.setDate(start.getDate() - 1);
      return { key: 'isha', start, end: new Date(fajr.start), index: SALAH_ORDER.indexOf('isha') };
    }

    return { key: null, start: null, end: null, index: -1 };
  }

  /** Next farz prayer that starts after now (today), else tomorrow's Fajr. Returns its start (ms) or null. */
  private updateNextFarz(): number | null {
    const now = locationNow(this.settings?.location).getTime();
    const todayNext = this.farzOrder.find((key) => {
      const salah = this.salahTimes[key];
      return !!salah && new Date(salah.start).getTime() > now;
    });
    const key = todayNext ?? 'fajr';
    const salah = this.salahTimes[key];
    if (!salah) {
      this.nextFarz = null;
      this.nextCountdown = '';
      return null;
    }
    const start = new Date(salah.start);
    if (!todayNext) {
      start.setDate(start.getDate() + 1); // tomorrow's Fajr ≈ today's Fajr + 1 day
    }
    const diff = Math.max(0, start.getTime() - now);
    this.nextFarz = { key, time: this.formatPrayerTime(start) };
    this.nextCountdown = `${this.pad(Math.floor(diff / 3600000))}:${this.pad(Math.floor((diff % 3600000) / 60000))}:${this.pad(Math.floor((diff % 60000) / 1000))}`;
    return start.getTime();
  }

  /* ---------------- HELPERS ---------------- */

  pad(num: number): string {
    return num < 10 ? '0' + num : String(num);
  }

  private formatPrayerTime(date: Date): string {
    return this.i18n.formatPrayerTime(date, (this.settings?.timeFormat ?? '12h') !== '24h');
  }

  get currentSalahDetails(): SalahTime | null {
    if (!this.currentSalah) {
      return null;
    }

    return this.salahTimes[this.currentSalah] ?? null;
  }

  updateDates() {
    const now = locationNow(this.settings?.location);
    this.dayOfWeek = this.i18n.formatDate(now, { weekday: 'long' });
    this.day = String(now.getDate());
    this.month = this.i18n.formatDate(now, { month: 'long' });
    this.year = String(now.getFullYear());
  }
}
