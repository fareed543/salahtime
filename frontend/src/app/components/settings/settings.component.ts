import { Component, OnDestroy, OnInit } from '@angular/core';
import { FormBuilder, FormGroup } from '@angular/forms';
import { MatDialog } from '@angular/material/dialog';
import { LocalNotifications } from '@capacitor/local-notifications';
import { Subject } from 'rxjs';
import { filter, takeUntil } from 'rxjs/operators';

import {
  SalahMethodConfig,
  SalahSettings,
  SettingsData
} from 'src/app/models/salah.model';
import { Capacitor } from '@capacitor/core';
import { NotificationService } from 'src/app/services/notification.service';
import { NotifyService } from 'src/app/services/notify.service';
import { SettingsService } from 'src/app/services/settings.service';
import { AppTranslateService } from 'src/app/services/translate.service';
import {
  AzanReminderDialogComponent,
  AzanReminderDialogResult
} from 'src/app/shared/azan-reminder-dialog/azan-reminder-dialog.component';

@Component({
  selector: 'app-settings',
  templateUrl: './settings.component.html',
  styleUrls: ['./settings.component.scss', './settings-native.component.scss']
})
export class SettingsComponent implements OnInit, OnDestroy {
  readonly farzOffsets = [
    { key: 'sahriOffset', label: 'SAHRI' },
    { key: 'fajrOffset', label: 'FAJR' },
    { key: 'dhuhrOffset', label: 'DHUHR' },
    { key: 'asrOffset', label: 'ASR' },
    { key: 'iftarOffset', label: 'IFTAR' },
    { key: 'maghribOffset', label: 'MAGHRIB' },
    { key: 'ishaOffset', label: 'ISHA' }
  ];

  /** Days the Hijri date can be moved either way from the selected location's date. */
  readonly hijriOffsetLimit = 2;
  readonly calculationMethods = SettingsData;
  salahSettingsForm!: FormGroup;
  scheduledNotifications: any[] = [];
  testingNotification = false;
  /** Android 14+: the full-screen azan alarm is switched off for the app (CR-017). */
  fullScreenAlarmBlocked = false;
  /** CR-032: the Android app uses the grouped settings layout (prototype s-set); the website keeps its page. */
  readonly isNativeApp = Capacitor.isNativePlatform();
  showAdjust = false;
  showScheduled = false;
  showLanguages = false;
  methodSheetOpen = false;

  private readonly destroy$ = new Subject<void>();
  private formInitialized = false;
  private lastNotificationHash: string | null = null;

  constructor(
    private fb: FormBuilder,
    private settingsService: SettingsService,
    private notificationService: NotificationService,
    private matDialog: MatDialog,
    public i18n: AppTranslateService,
    private notify: NotifyService
  ) {}

  ngOnInit(): void {
    this.settingsService.settings$
      .pipe(filter(Boolean), takeUntil(this.destroy$))
      .subscribe((settings) => {
        this.initOrUpdateForm(settings!);
        void this.syncNotificationsWhenNeeded(settings!);
      });

    void this.loadScheduledNotificationsIfPermission();
  }

  ngOnDestroy(): void {
    this.destroy$.next();
    this.destroy$.complete();
  }

  /** Android app only: "Test in 10 s" — ring through the real alarm scheduler so the screen can be turned off first. */
  readonly canTestDelayed = this.notificationService.usesNativeAzanAlarm;

  openTestNotificationDialog(delayMs = 0): void {
    const dialogRef = this.matDialog.open(AzanReminderDialogComponent, {
      panelClass: 'azan-reminder-dialog-panel',
      data: {
        selectedAzanId: 'default',
        salahName: this.i18n.translateWithParams('TEST_NOTIFICATION.TITLE', {})
      }
    });

    dialogRef.afterClosed()
      .pipe(
        filter((result): result is AzanReminderDialogResult => !!result?.azanId),
        takeUntil(this.destroy$)
      )
      .subscribe((result) => void this.sendTestNotification(result.azanId, delayMs));
  }

  async onReset(): Promise<void> {
    await this.settingsService.resetToDefaults();
    await this.notificationService.cancelAllSalahNotifications();
    this.scheduledNotifications = [];
  }

  increment(control: string): void {
    const ctrl = this.salahSettingsForm.get(control);
    if (!ctrl) return;
    ctrl.setValue((Number(ctrl.value) || 0) + 1);
  }

  decrement(control: string): void {
    const ctrl = this.salahSettingsForm.get(control);
    if (!ctrl) return;
    ctrl.setValue((Number(ctrl.value) || 0) - 1);
  }

  /** Native Settings: pick a language from the inline list (same change as the header language sheet). */
  chooseLanguage(code: string): void {
    this.i18n.use(code);
    this.showLanguages = false;
  }

  setControl(name: string, value: string): void {
    this.salahSettingsForm.get(name)?.setValue(value);
  }

  /** The method picked in the calculation sheet; the sheet closes at once. */
  chooseMethod(id: string): void {
    this.setControl('calculationMethod', id);
    this.methodSheetOpen = false;
  }

  get selectedMethod(): SalahMethodConfig | undefined {
    const id = this.salahSettingsForm?.get('calculationMethod')?.value;
    return this.calculationMethods.find(method => method.id === id);
  }

  get currentLanguageName(): string {
    const code = this.i18n.current();
    return this.i18n.availableWithNames().find(lang => lang.code === code)?.name ?? '';
  }

  private initOrUpdateForm(settings: SalahSettings): void {
    if (!this.formInitialized) {
      this.salahSettingsForm = this.fb.group({
        calculationMethod: [settings.calculationMethod],
        madhab: [settings.madhab],
        timeFormat: [settings.timeFormat ?? '12h'],
        location: [settings.location],
        enableNotifications: [settings.enableNotifications],
        sahriOffset: [settings.sahriOffset ?? 0],
        fajrOffset: [settings.fajrOffset ?? 0],
        dhuhrOffset: [settings.dhuhrOffset ?? 0],
        asrOffset: [settings.asrOffset ?? 0],
        iftarOffset: [settings.iftarOffset ?? 0],
        maghribOffset: [settings.maghribOffset ?? 0],
        ishaOffset: [settings.ishaOffset ?? 0],
        hijriOffset: [settings.hijriOffset ?? 0]
      });

      this.salahSettingsForm.valueChanges
        .pipe(takeUntil(this.destroy$))
        .subscribe((value) => {
          const current = this.settingsService.getCurrentSettings();
          // CR-027: a method / madhab picked here is the user's own; moving to another country keeps it.
          const picked = value.calculationMethod !== current.calculationMethod || value.madhab !== current.madhab;
          this.settingsService.updateSettings({
            ...current,
            ...value,
            methodChosen: current.methodChosen || picked
          });
        });
      this.formInitialized = true;
      return;
    }

    this.salahSettingsForm.patchValue({
      ...settings,
    }, { emitEvent: false });
  }

  private async syncNotificationsWhenNeeded(settings: SalahSettings): Promise<void> {
    const hash = JSON.stringify({
      enabled: settings.enableNotifications,
      location: settings.location,
      calculationMethod: settings.calculationMethod,
      madhab: settings.madhab,
      offsets: {
        sahri: settings.sahriOffset,
        fajr: settings.fajrOffset,
        dhuhr: settings.dhuhrOffset,
        asr: settings.asrOffset,
        maghrib: settings.maghribOffset,
        iftar: settings.iftarOffset,
        isha: settings.ishaOffset
      }
    });

    if (hash === this.lastNotificationHash) return;
    this.lastNotificationHash = hash;

    if (settings.enableNotifications) {
      await this.notificationService.syncSalahNotifications();
    } else {
      await this.notificationService.cancelAllSalahNotifications();
    }
    setTimeout(() => void this.loadScheduledNotifications(), 1000);
  }

  private async sendTestNotification(azanId: string, delayMs = 0): Promise<void> {
    this.testingNotification = true;

    try {
      const scheduled = await this.notificationService.showTestNotification({
        sound: azanId === 'default' ? 'default' : 'azan',
        azanId
      }, delayMs);
      if (scheduled) {
        this.notify.success(this.i18n.translateWithParams(delayMs ? 'SETTINGS_PAGE.TEST_IN_10S_SET' : 'SETTINGS_PAGE.TEST_NOTIFICATION_SCHEDULED', {}));
      } else {
        this.notify.error(this.i18n.translateWithParams('SETTINGS_PAGE.TEST_NOTIFICATION_PERMISSION', {}));
      }
    } catch {
      this.notify.error(this.i18n.translateWithParams('SETTINGS_PAGE.TEST_NOTIFICATION_ERROR', {}));
    } finally {
      this.testingNotification = false;
    }
  }

  private async loadScheduledNotificationsIfPermission(): Promise<void> {
    const permission = await LocalNotifications.checkPermissions();
    if (permission.display === 'granted') {
      await this.loadScheduledNotifications();
    }
  }

  private async loadScheduledNotifications(): Promise<void> {
    const pending = await LocalNotifications.getPending();
    // CR-017: azans are native alarms on Android; show them with the other reminders, soonest first.
    const azanAlarms = await this.notificationService.listNativeAzanAlarms();
    this.scheduledNotifications = [...(pending.notifications || []), ...azanAlarms]
      .sort((a: any, b: any) => new Date(a.schedule?.at ?? 0).getTime() - new Date(b.schedule?.at ?? 0).getTime());
    this.fullScreenAlarmBlocked = !(await this.notificationService.isFullScreenAlarmAllowed());
  }

  /** Opens Android's "Full-screen notifications" setting for SalahTime (CR-017). */
  async allowFullScreenAlarm(): Promise<void> {
    await this.notificationService.openFullScreenAlarmSettings();
  }
}
