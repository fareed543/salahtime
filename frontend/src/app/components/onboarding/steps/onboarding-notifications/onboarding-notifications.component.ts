import { Component, EventEmitter, Output } from '@angular/core';
import { ReminderPermissionsService } from 'src/app/services/reminder-permissions.service';

/**
 * CR-032 easy setup 3: one tap for the Android notification pop-up. Battery and lock-screen alarm are
 * no longer asked here (sleep-safe alarms and Play-granted full-screen alarms do not need them).
 */
@Component({
  selector: 'app-onboarding-notifications',
  templateUrl: './onboarding-notifications.component.html'
})
export class OnboardingNotificationsComponent {
  // Emits whether notification permission ended up granted.
  @Output() turnOn = new EventEmitter<boolean>();

  busy = false;

  constructor(private permissions: ReminderPermissionsService) {}

  async yesRemindMe(): Promise<void> {
    if (this.busy) {
      return;
    }

    this.busy = true;
    try {
      const granted = await this.permissions.request('notifications');
      this.turnOn.emit(granted);
    } finally {
      this.busy = false;
    }
  }

  notNow(): void {
    this.turnOn.emit(false);
  }
}
