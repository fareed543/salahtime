import { AzanAlarmNative } from 'src/app/plugins/azan-alarm.plugin';
import { DOCUMENT } from '@angular/common';
import { Component, HostListener, Inject, Injector, OnInit, ViewChild, ViewContainerRef, createNgModule } from '@angular/core';
import { Capacitor } from '@capacitor/core';
import { NavigationEnd, Router } from '@angular/router';
import { AnalyticsService } from './services/analytics.service';
import { AppReviewService } from './services/app-review.service';
import { LocalStorageService } from './services/local-storage.service';
import { LocationService } from './services/location.service';
import { NotificationService } from './services/notification.service';
import { PrayerNotificationSyncService } from './services/prayer-notification-sync.service';
import { SeoService } from './services/seo.service';
import { SettingsService } from './services/settings.service';
import { SpinnerService } from './services/spinner.service';
import { AppTranslateService } from './services/translate.service';

@Component({
  selector: 'app-root',
  templateUrl: './app.component.html',
  styleUrls: ['./app.component.scss']
})
export class AppComponent implements OnInit {
  readonly onboardingFlagKey = 'mobile_onboarding_completed';
  private readonly startupStepTimeoutMs = 7000;
  readonly isNativeApp = Capacitor.isNativePlatform();
  private lastScrollTop = 0;
  initialized = !this.isNativeApp;
  showOnboarding = false;
  startupMessage = 'Preparing SalahTime...';
  startupProgress = 8;
  @ViewChild('onboardingHost', { read: ViewContainerRef, static: true })
  private onboardingHost!: ViewContainerRef;

  constructor(
    private injector: Injector,
    @Inject(DOCUMENT) private document: Document,
    private settingsService: SettingsService,
    private locationService: LocationService,
    private notificationService: NotificationService,
    private prayerSyncService: PrayerNotificationSyncService,
    private seoService: SeoService,
    private analyticsService: AnalyticsService,
    private localStorageService: LocalStorageService,
    private spinnerService: SpinnerService,
    private i18n: AppTranslateService,
    private router: Router,
    private appReviewService: AppReviewService
  ) {}

  async ngOnInit(): Promise<void> {
    // CR-032 app: lets global CSS turn the azan/settings dialogs into bottom sheets (prototype sheets).
    if (this.isNativeApp) {
      document.body.classList.add('native-app');
    }
    this.loadTemplateStyles();
    this.appReviewService.recordActiveDay();

    this.seoService.init();
    this.initializeAnalyticsWhenIdle();

    this.router.events.subscribe(event => {
      if (event instanceof NavigationEnd && (this.isNativeApp || this.router.url.split(/[?#]/, 1)[0] !== '/')) {
        this.loadTemplateStyles();
      }
    });

    await this.runStartupStep('Loading language...', 20, () => this.i18n.init());
    await this.runStartupStep('Loading settings...', 36, () => this.settingsService.init());
    this.showOnboarding = this.shouldShowMobileOnboarding();

    // CR-032: show the first screen as soon as the onboarding decision is known (no in-app splash).
    if (this.isNativeApp) {
      this.initialized = true;
      void AzanAlarmNative.appReady().catch(() => undefined);
    }

    if (this.isNativeApp && !this.showOnboarding) {
      await this.runStartupStep('Preparing notifications...', 52, () => this.notificationService.ensureDefaultNotificationChannel());
      await this.runStartupStep(
        'Preparing location...',
        68,
        () => this.locationService.primeWebLocationOnAppLoad(),
        'Unable to prepare location on app launch'
      );
      await this.runStartupStep(
        'Checking notification permission...',
        82,
        () => this.notificationService.ensurePermissionOnLaunchIfNeeded()
      );
      await this.runStartupStep('Syncing prayer reminders...', 94, () => this.prayerSyncService.syncOnLaunch());
      this.prayerSyncService.startDailyRefreshWatcher();
      this.startPushNotifications();
    }

    this.setStartupProgress('Opening dashboard...', 100);
    this.initialized = true;
    this.applyThemeScrollState();
    this.spinnerService.reset();
    if (this.showOnboarding) {
      await this.showOnboardingScreen();
    }
  }

  /**
   * Onboarding only runs in the native app on first launch, so it is a separate chunk instead of part
   * of the bundle every website visitor downloads (PERF-01/02).
   */
  private async showOnboardingScreen(): Promise<void> {
    const [{ OnboardingModule }, { OnboardingComponent }] = await Promise.all([
      import('./components/onboarding/onboarding.module'),
      import('./components/onboarding/onboarding.component')
    ]);
    const ref = this.onboardingHost.createComponent(OnboardingComponent, {
      ngModuleRef: createNgModule(OnboardingModule, this.injector)
    });
    ref.instance.completed.subscribe(() => {
      ref.destroy();
      void this.onOnboardingCompleted();
    });
  }

  /** NF-013: push listeners + registration (only asks permission from the Home card). Lazy, off the startup path. */
  private startPushNotifications(): void {
    void import('./services/push.service')
      .then(({ PushService }) => this.injector.get(PushService).start())
      .catch((error) => console.warn('Push notifications not started', error));
  }

  async onOnboardingCompleted(): Promise<void> {
    this.showOnboarding = false;
    this.prayerSyncService.startDailyRefreshWatcher();
    void this.prayerSyncService.syncOnLaunch('onboarding-complete');
  }

  @HostListener('window:scroll')
  onWindowScroll(): void {
    this.applyThemeScrollState();
  }

  @HostListener('document:visibilitychange')
  async onVisibilityChange(): Promise<void> {
    if (!this.document.hidden) {
      this.appReviewService.recordActiveDay();
    }
    if (!this.document.hidden && this.initialized && !this.showOnboarding) {
      await this.prayerSyncService.syncOnResume();
    }
  }

  private loadTemplateStyles(): void {
    if (this.document.getElementById('adminuiux-template-css')) {
      return;
    }

    const link = this.document.createElement('link');
    link.id = 'adminuiux-template-css';
    link.rel = 'stylesheet';
    link.href = 'assets/css/app.css';
    this.document.head.appendChild(link);
  }

  private initializeAnalyticsWhenIdle(): void {
    const initialize = () => this.analyticsService.init();
    const idleCallback = (window as Window & {
      requestIdleCallback?: (callback: () => void, options?: { timeout: number }) => number;
    }).requestIdleCallback;

    if (idleCallback) {
      idleCallback(initialize, { timeout: 4000 });
    } else {
      window.setTimeout(initialize, 1500);
    }
  }

  private applyThemeScrollState(): void {
    const body = this.document.body;
    const scrollTop = this.document.defaultView?.scrollY
      ?? this.document.documentElement.scrollTop
      ?? body.scrollTop
      ?? 0;
    const maxScrollableTop = this.document.documentElement.scrollHeight - 50;
    const header = this.document.querySelector('.adminuiux-header');

    if (scrollTop > 30) {
      header?.classList.add('active');
    } else {
      header?.classList.remove('active');
    }

    if (scrollTop + this.document.documentElement.clientHeight > maxScrollableTop || scrollTop < 50) {
      body.classList.add('scrollup');
      body.classList.remove('scrolldown');
      this.lastScrollTop = scrollTop;
      return;
    }

    if (scrollTop > this.lastScrollTop) {
      body.classList.add('scrolldown');
      body.classList.remove('scrollup');
    } else {
      body.classList.add('scrollup');
      body.classList.remove('scrolldown');
    }

    this.lastScrollTop = scrollTop;
  }

  private shouldShowMobileOnboarding(): boolean {
    return this.isNativeApp && !this.localStorageService.hasNonEmptyItem(this.onboardingFlagKey);
    // return !this.localStorageService.hasNonEmptyItem(this.onboardingFlagKey);
  }

  private async runStartupStep(
    message: string,
    progress: number,
    task: () => Promise<unknown>,
    warningMessage = `Startup step failed: ${message}`
  ): Promise<void> {
    this.setStartupProgress(message, progress);

    try {
      await this.withStartupTimeout(task(), message);
    } catch (error) {
      console.warn(warningMessage, error);
    }
  }

  private setStartupProgress(message: string, progress: number): void {
    this.startupMessage = message;
    this.startupProgress = progress;
  }

  private async withStartupTimeout<T>(task: Promise<T>, label: string): Promise<T | void> {
    let timeoutId: number | undefined;
    const timeout = new Promise<void>((resolve) => {
      timeoutId = window.setTimeout(() => {
        console.warn(`Startup step timed out: ${label}`);
        resolve();
      }, this.startupStepTimeoutMs);
    });

    const result = await Promise.race([task, timeout]);
    if (timeoutId !== undefined) {
      window.clearTimeout(timeoutId);
    }
    return result;
  }
}
