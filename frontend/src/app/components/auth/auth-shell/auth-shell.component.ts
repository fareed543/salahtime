import { DOCUMENT } from '@angular/common';
import { Capacitor } from '@capacitor/core';
import { Component, Inject, OnInit } from '@angular/core';
import { NavigationEnd, Router } from '@angular/router';
import { filter } from 'rxjs/operators';
import { AuthApiService } from 'src/app/services/auth-api.service';
import { environment } from 'src/environments/environment';
import { BackNavigationService } from 'src/app/services/back-navigation.service';

@Component({
  selector: 'app-auth-shell',
  templateUrl: './auth-shell.component.html',
  styleUrls: ['./auth-shell.component.scss']
})
export class AuthShellComponent implements OnInit {
  /** CR-032: the Android app hides the web theme picker. */
  readonly isNativeApp = Capacitor.isNativePlatform();
  currentUrl = '';
  readonly appVersion = environment.appVersion;
  readonly copyrightYear = this.buildCopyrightYear();

  constructor(
    @Inject(DOCUMENT) private document: Document,
    private backNavigation: BackNavigationService,
    private router: Router,
    private authService: AuthApiService
  ) {}

  ngOnInit(): void {
    if (this.authService.hasValidSession()) {
      void this.router.navigate(['/']);
      return;
    }

    this.document.body.classList.add('auth-route');
    this.document.body.classList.remove('sidebar-open');
    this.document.body.style.paddingBottom = '0px';
    this.currentUrl = this.router.url;
    this.router.events
      .pipe(filter((event): event is NavigationEnd => event instanceof NavigationEnd))
      .subscribe((event) => {
        this.currentUrl = event.urlAfterRedirects;
      });
  }

  get headerAction(): { label: string; link: string; queryParams?: Record<string, string> } | null {
    const returnUrl = this.router.parseUrl(this.currentUrl).queryParams['returnUrl'];
    const queryParams = returnUrl ? { returnUrl } : undefined;

    if (this.currentUrl.startsWith('/login')) {
      return { label: 'Sign up', link: '/register', queryParams };
    }

    if (
      this.currentUrl.startsWith('/register') ||
      this.currentUrl.startsWith('/forgot-password') ||
      this.currentUrl.startsWith('/verify-password-otp') ||
      this.currentUrl.startsWith('/reset-password')
    ) {
      return { label: 'Sign in', link: '/login', queryParams };
    }

    return null;
  }

  goBack(): void {
    if (this.currentUrl.startsWith('/login')) {
      this.router.navigate(['/']);
      return;
    }

    if (
      this.currentUrl.startsWith('/register') ||
      this.currentUrl.startsWith('/forgot-password') ||
      this.currentUrl.startsWith('/verify-password-otp') ||
      this.currentUrl.startsWith('/reset-password')
    ) {
      this.router.navigate(['/login']);
      return;
    }

    this.backNavigation.back('/');
  }

  private buildCopyrightYear(): string {
    const currentYear = new Date().getFullYear();
    return currentYear > 2025 ? `2025-${currentYear}` : '2025';
  }
}
