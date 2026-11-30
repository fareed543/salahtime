import { Component, EventEmitter, Input, Output } from '@angular/core';
import { OnboardingPrayerTime } from '../../onboarding.models';

/** CR-032 easy setup 2: city, today's five times, madhab (Change), then one confirm button. */
@Component({
  selector: 'app-onboarding-confirm-location',
  templateUrl: './onboarding-confirm-location.component.html'
})
export class OnboardingConfirmLocationComponent {
  @Input() selectedLocation: any | null = null;
  @Input() todayTimes: OnboardingPrayerTime[] = [];
  @Input() selectedMadhab = 'Hanafi';
  @Output() next = new EventEmitter<void>();
  @Output() changeLocation = new EventEmitter<void>();
  @Output() madhabChange = new EventEmitter<string>();

  showMadhabOptions = false;

  chooseMadhab(madhab: string): void {
    this.showMadhabOptions = false;
    this.madhabChange.emit(madhab);
  }
}
