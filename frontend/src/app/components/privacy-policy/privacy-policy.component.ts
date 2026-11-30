import { Capacitor } from '@capacitor/core';
import { Component } from '@angular/core';

@Component({
  selector: 'app-privacy-policy',
  templateUrl: './privacy-policy.component.html',
  styleUrls: ['./privacy-policy.component.scss']
})
export class PrivacyPolicyComponent {
  /** CR-032: the Android app shows collapsible sections (prototype s-privacy). */
  readonly isNativeApp = Capacitor.isNativePlatform();

}
