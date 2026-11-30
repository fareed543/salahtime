import { Injectable } from '@angular/core';
import { InAppReview } from '@capacitor-community/in-app-review';
import { DeviceInfoService } from './device-info.service';
import { LocalStorageService } from './local-storage.service';

interface ActiveDays {
  count: number;
  lastDay: string;
}

/**
 * Asks for a Google Play rating with the official in-app review sheet.
 *
 * The app can't tell whether someone has already rated it or what they chose; Google Play skips
 * the sheet on its own for people who already reviewed or were asked recently. On top of that we
 * only ask in the Android app, after the app was used on at least two different days, right after a
 * finished moment — the person marks all of today's prayers, or a Zikar dhikr reaches its target
 * (a deliberate tap, never on launch) — and at most every 60 days (CR-015).
 * Google Play policy: no "do you like the app?" pre-question and no rewards for rating.
 */
@Injectable({
  providedIn: 'root'
})
export class AppReviewService {
  private readonly activeDaysKey = 'app_review_active_days';
  private readonly lastRequestKey = 'app_review_last_requested_at';
  private readonly minActiveDays = 2;
  private readonly minDaysBetweenRequests = 60;

  constructor(
    private deviceInfo: DeviceInfoService,
    private localStorage: LocalStorageService,
  ) {}

  private get isAndroidApp(): boolean {
    return this.deviceInfo.isNativeApp() && this.deviceInfo.isAndroid();
  }

  /** Call on app start; counts each calendar day the app is used once. */
  recordActiveDay(): void {
    if (!this.isAndroidApp) {
      return;
    }

    const today = this.dayKey(new Date());
    const days = this.localStorage.getItem<ActiveDays>(this.activeDaysKey) ?? { count: 0, lastDay: '' };
    if (days.lastDay !== today) {
      this.localStorage.setItem(this.activeDaysKey, { count: days.count + 1, lastDay: today });
    }
  }

  /** Call after the person marks prayers; asks only once all of today's prayers are marked. */
  onPrayersMarked(allTodayPrayed: boolean): void {
    if (allTodayPrayed) {
      this.askIfDue();
    }
  }

  /** Call when a Zikar dhikr reaches its target count. */
  onZikarTargetReached(): void {
    this.askIfDue();
  }

  /** Requests Google Play's sheet; separate so tests can replace it. */
  protected requestSheet(): void {
    InAppReview.requestReview().catch(error => console.warn('In-app review unavailable', error));
  }

  /**
   * CR-032 "Rate" in More: the person asked for it, so no due-check. Resolves false when the sheet
   * cannot be opened (web, or Google refuses the request), so the caller can open the Play page.
   */
  async requestRatingNow(): Promise<boolean> {
    if (!this.deviceInfo.isNativeApp()) {
      return false;
    }

    try {
      await InAppReview.requestReview();
      return true;
    } catch (error) {
      console.warn('In-app review unavailable', error);
      return false;
    }
  }

  private askIfDue(): void {
    if (!this.isAndroidApp || !this.isDue()) {
      return;
    }

    this.localStorage.setItem(this.lastRequestKey, new Date().toISOString());
    // Let the tick / count animation finish before Google Play's sheet slides up.
    setTimeout(() => this.requestSheet(), 1200);
  }

  private isDue(): boolean {
    const days = this.localStorage.getItem<ActiveDays>(this.activeDaysKey);
    if (!days || days.count < this.minActiveDays) {
      return false;
    }

    const lastRequest = this.localStorage.getItem<string>(this.lastRequestKey);
    if (!lastRequest) {
      return true;
    }

    const daysSince = (Date.now() - new Date(lastRequest).getTime()) / 86_400_000;
    return !(daysSince < this.minDaysBetweenRequests);
  }

  private dayKey(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
  }
}
