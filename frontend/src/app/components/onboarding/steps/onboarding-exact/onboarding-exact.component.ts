import { Component, EventEmitter, HostListener, OnInit, Output } from '@angular/core';
import { ReminderPermissionsService } from 'src/app/services/reminder-permissions.service';

/**
 * CR-032 easy setup 4: one guided switch for "Alarms & reminders" (exact alarms). Android 14+ turns it
 * off for new installs; without it an azan can be up to an hour late. Skipping is allowed.
 */
@Component({
  selector: 'app-onboarding-exact',
  templateUrl: './onboarding-exact.component.html'
})
export class OnboardingExactComponent implements OnInit {
  @Output() done = new EventEmitter<void>();

  allowed = false;
  busy = false;

  constructor(private permissions: ReminderPermissionsService) {}

  async ngOnInit(): Promise<void> {
    await this.refresh();
  }

  /** Back from the system screen: the switch state decides whether to move on. */
  @HostListener('document:visibilitychange')
  async onVisibilityChange(): Promise<void> {
    if (!document.hidden && !this.busy) {
      await this.refresh();
    }
  }

  async openSwitch(): Promise<void> {
    if (this.busy) {
      return;
    }

    this.busy = true;
    try {
      this.allowed = await this.permissions.request('exactAlarms');
    } finally {
      this.busy = false;
    }

    if (this.allowed) {
      this.done.emit();
    }
  }

  skip(): void {
    this.done.emit();
  }

  private async refresh(): Promise<void> {
    const status = await this.permissions.getStatus();
    this.allowed = status.exactAlarms;
    if (this.allowed) {
      this.done.emit();
    }
  }
}
