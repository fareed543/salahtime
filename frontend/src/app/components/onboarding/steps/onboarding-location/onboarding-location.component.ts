import { Component, EventEmitter, Input, Output } from '@angular/core';

/** CR-032 easy setup 2: where are you — GPS or search. */
@Component({
  selector: 'app-onboarding-location',
  templateUrl: './onboarding-location.component.html'
})
export class OnboardingLocationComponent {
  @Input() isLoadingLocation = false;
  /** True after a GPS attempt failed or was denied; shows the hint to allow it or search. */
  @Input() locationOff = false;
  @Output() useCurrentLocation = new EventEmitter<void>();
  @Output() manualSearch = new EventEmitter<void>();
}
