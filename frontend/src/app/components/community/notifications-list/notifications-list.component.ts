import { CommonModule } from '@angular/common';
import { HttpClient } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { TranslateModule } from '@ngx-translate/core';
import { Capacitor } from '@capacitor/core';
import { environment } from 'src/environments/environment';
import { PushPermission, PushService } from 'src/app/services/push.service';
import { LoadingSpinnerComponent } from 'src/app/shared/loading-spinner/loading-spinner.component';
import { ScreenHeaderComponent } from 'src/app/shared/screen-header/screen-header.component';

interface Announcement {
  id: number;
  title: string;
  message: string;
  publishedAt: string | null;
}

interface AnnouncementGroup {
  labelKey: string;
  items: Announcement[];
}

/**
 * NF-013: announcements published in the back office, newest first. Tapping a push notification
 * opens this screen; it also serves users who turned push notifications off, and the website.
 * CR-032 (app): grouped Today / This week / Earlier, two-line preview (prototype s-notif).
 */
@Component({
  selector: 'app-notifications-list',
  standalone: true,
  imports: [CommonModule, TranslateModule, LoadingSpinnerComponent, ScreenHeaderComponent],
  template: `
    <div class="row gx-3">
      <div class="col-12">
        <app-screen-header [title]="'ANNOUNCEMENTS.TITLE' | translate" [subtitle]="isNativeApp ? '' : ('ANNOUNCEMENTS.SUBTITLE' | translate)" [showBack]="true" backFallback="/"></app-screen-header>
      </div>

      <div class="col-12" *ngIf="permission === 'prompt' || permission === 'denied'">
        <div class="nl-hint">
          <i class="bi bi-bell-slash" aria-hidden="true"></i>
          <span>{{ (permission === 'denied' ? 'ANNOUNCEMENTS.OFF_DENIED' : 'ANNOUNCEMENTS.OFF_PROMPT') | translate }}</span>
          <button *ngIf="permission === 'prompt'" type="button" class="btn btn-sm btn-theme" (click)="turnOn()">{{ 'PUSH.TURN_ON' | translate }}</button>
        </div>
      </div>

      <div class="col-12" *ngIf="loading">
        <app-loading-spinner [label]="'ANNOUNCEMENTS.TITLE' | translate"></app-loading-spinner>
      </div>

      <div class="col-12" *ngIf="!loading">
        <p class="text-secondary" *ngIf="error">{{ 'ANNOUNCEMENTS.LOAD_ERROR' | translate }}</p>
        <div class="nl-empty" *ngIf="!error && !items.length">
          <i class="bi bi-bell" aria-hidden="true"></i>
          <p>{{ 'ANNOUNCEMENTS.EMPTY' | translate }}</p>
        </div>

        <!-- CR-032 app: grouped list (prototype s-notif) -->
        <ng-container *ngIf="isNativeApp && items.length">
          <div class="nl-group" *ngFor="let group of groups">
            <span class="nl-day">{{ group.labelKey | translate }}</span>
            <div class="nl-card">
              <div class="nl-item" *ngFor="let item of group.items; trackBy: trackById">
                <span class="nl-item-icon" aria-hidden="true"><i class="bi bi-megaphone"></i></span>
                <span class="nl-item-copy">
                  <b class="nl-item-title">{{ item.title }}</b>
                  <span class="nl-item-preview">{{ item.message }}</span>
                </span>
                <time class="nl-item-time" *ngIf="item.publishedAt" [attr.datetime]="item.publishedAt">{{ toDate(item.publishedAt) | date:timeFormatFor(item) }}</time>
              </div>
            </div>
          </div>
        </ng-container>

        <!-- Website (unchanged) -->
        <ul class="nl-list" *ngIf="!isNativeApp && items.length">
          <li *ngFor="let item of items; trackBy: trackById" class="card adminuiux-card border-0 shadow-sm">
            <div class="card-body">
              <h2 class="nl-title">{{ item.title }}</h2>
              <p class="nl-message">{{ item.message }}</p>
              <time class="nl-date" *ngIf="item.publishedAt" [attr.datetime]="item.publishedAt">{{ toDate(item.publishedAt) | date:'d MMM y, h:mm a' }}</time>
            </div>
          </li>
        </ul>
      </div>
    </div>
  `,
  styles: [`
    .nl-hint { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem 0.75rem; margin-bottom: 0.75rem; padding: 0.75rem 1rem; border-radius: 0.75rem; background: rgba(17, 116, 99, 0.08); font-size: 0.875rem; }
    .nl-hint span { flex: 1 1 12rem; min-width: 0; }
    .nl-hint i { color: #117463; }
    .nl-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.75rem; }
    .nl-title { margin: 0 0 0.35rem; font-size: 1rem; font-weight: 700; overflow-wrap: anywhere; }
    .nl-message { margin: 0 0 0.5rem; white-space: pre-line; overflow-wrap: anywhere; }
    .nl-date { font-size: 0.8125rem; color: #5f7470; }
    .nl-empty { padding: 3rem 1rem; text-align: center; color: #5f7470; }
    .nl-empty i { font-size: 2rem; color: #117463; }
    .nl-group { display: flex; flex-direction: column; gap: 6px; margin-bottom: 14px; }
    .nl-day { margin: 0 2px; font-size: 12px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: #5f7470; }
    .nl-card { overflow: hidden; background: #fff; border-radius: 18px; box-shadow: 0 1px 3px rgba(15, 47, 41, 0.08); }
    .nl-item { display: flex; align-items: flex-start; gap: 12px; padding: 12px 14px; border-bottom: 1px solid #e2ebe8; }
    .nl-item:last-child { border-bottom: 0; }
    .nl-item-icon { width: 40px; height: 40px; flex: none; border-radius: 12px; display: grid; place-items: center; background: #e3f4ef; color: #0e7c6b; font-size: 18px; }
    .nl-item-copy { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
    .nl-item-title { font-size: 14.5px; font-weight: 700; overflow-wrap: anywhere; }
    .nl-item-preview { color: #5f7470; font-size: 13px; line-height: 1.35; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; white-space: pre-line; overflow-wrap: anywhere; }
    .nl-item-time { flex: none; color: #5f7470; font-size: 12px; font-weight: 600; }
  `]
})
export class NotificationsListComponent implements OnInit {
  /** CR-032: the Android app shows the grouped list; the website keeps its own list. */
  readonly isNativeApp = Capacitor.isNativePlatform();
  items: Announcement[] = [];
  groups: AnnouncementGroup[] = [];
  loading = true;
  error = false;
  permission: PushPermission = 'unsupported';

  constructor(private http: HttpClient, private push: PushService) {}

  ngOnInit(): void {
    this.push.permission$.subscribe((value) => this.permission = value);
    this.http.get<{ list: Announcement[] }>(`${environment.apiUrl}admin/public-notifications`).subscribe({
      next: (response) => {
        this.items = response?.list ?? [];
        this.groups = this.groupByDay(this.items);
        this.loading = false;
      },
      error: () => {
        this.error = true;
        this.loading = false;
      }
    });
  }

  trackById = (_: number, item: Announcement): number => item.id;

  /** MySQL "Y-m-d H:i:s" as a local date. */
  toDate(value: string): Date {
    return new Date(value.replace(' ', 'T'));
  }

  /** Today: clock time; this week: weekday; earlier: day and month. */
  timeFormatFor(item: Announcement): string {
    const date = item.publishedAt ? this.toDate(item.publishedAt) : new Date();
    const days = this.daysAgo(date);
    if (days === 0) {
      return 'h:mm a';
    }
    return days < 7 ? 'EEE' : 'd MMM';
  }

  async turnOn(): Promise<void> {
    await this.push.askPermission();
  }

  private groupByDay(items: Announcement[]): AnnouncementGroup[] {
    const today: Announcement[] = [];
    const week: Announcement[] = [];
    const earlier: Announcement[] = [];

    for (const item of items) {
      const days = item.publishedAt ? this.daysAgo(this.toDate(item.publishedAt)) : Number.MAX_SAFE_INTEGER;
      if (days === 0) {
        today.push(item);
      } else if (days < 7) {
        week.push(item);
      } else {
        earlier.push(item);
      }
    }

    return [
      { labelKey: 'ANNOUNCEMENTS.TODAY', items: today },
      { labelKey: 'ANNOUNCEMENTS.THIS_WEEK', items: week },
      { labelKey: 'ANNOUNCEMENTS.EARLIER', items: earlier }
    ].filter(group => group.items.length > 0);
  }

  /** Whole calendar days between the date and today (0 = today). */
  private daysAgo(date: Date): number {
    const startOfToday = new Date();
    startOfToday.setHours(0, 0, 0, 0);
    const startOfDate = new Date(date);
    startOfDate.setHours(0, 0, 0, 0);
    return Math.round((startOfToday.getTime() - startOfDate.getTime()) / 86_400_000);
  }
}
