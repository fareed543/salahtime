import { Component, EventEmitter, Output } from '@angular/core';
import { AppTranslateService } from 'src/app/services/translate.service';

/** CR-032 easy setup 1: the phone's language is pre-selected; "Choose another language" lists all. */
@Component({
  selector: 'app-onboarding-language',
  templateUrl: './onboarding-language.component.html'
})
export class OnboardingLanguageComponent {
  @Output() next = new EventEmitter<void>();

  showAllLanguages = false;

  constructor(public i18n: AppTranslateService) {}

  /**
   * Languages from the back office, each with its English name shown under the native one so every
   * option is recognisable at a glance. Read live: the list can arrive after the screen opens.
   */
  get languages(): { code: string; name: string; englishName: string }[] {
    return this.i18n.availableWithNames();
  }

  /** The language in use, shown big in the "Your language" card. */
  get currentLanguage(): { code: string; name: string; englishName: string } | undefined {
    return this.languages.find(lang => lang.code === this.i18n.current());
  }

  trackByCode(_index: number, lang: { code: string }): string {
    return lang.code;
  }
}
