import { DOCUMENT } from '@angular/common';
import { Component, Inject, OnInit } from '@angular/core';
import { Router } from '@angular/router';
import { environment } from 'src/environments/environment';
import { AuthApiService } from 'src/app/services/auth-api.service';
import { LocalStorageService } from 'src/app/services/local-storage.service';
import { AppReviewService } from 'src/app/services/app-review.service';
import { ShareAppService } from 'src/app/services/share-app.service';
import { playStoreLink } from 'src/app/utils/play-store-link';

interface StoredUserInfo {
  firstname?: string;
  lastname?: string;
}

@Component({
  selector: 'app-more',
  templateUrl: './more.component.html',
  styleUrls: ['./more.component.scss']
})
export class MoreComponent implements OnInit {
  readonly appVersion = environment.appVersion;
  readonly year = new Date().getFullYear();
  isLoggedIn = false;
  userName = '';
  userInitial = '';

  constructor(
    @Inject(DOCUMENT) private document: Document,
    private router: Router,
    private localStorageService: LocalStorageService,
    private authApiService: AuthApiService,
    private appReviewService: AppReviewService,
    private shareAppService: ShareAppService
  ) {}

  ngOnInit(): void {
    this.hydrateAuthState();
  }

  open(route: string): void {
    void this.router.navigateByUrl(route);
  }

  /** Community pages need a login; a guest is sent to Login instead. */
  openProtected(route: string): void {
    this.open(this.isLoggedIn ? route : '/login');
  }

  /** Google's in-app review sheet; the Play page opens when the sheet cannot be shown. */
  async rate(): Promise<void> {
    const shown = await this.appReviewService.requestRatingNow();
    if (!shown) {
      this.document.defaultView?.open(playStoreLink('more', this.router.url, 'app'), '_blank', 'noopener,noreferrer');
    }
  }

  share(): void {
    void this.shareAppService.share('menu');
  }

  logout(): void {
    // Same logout as the side menu had: server session ends, local copy cleared even when offline.
    this.authApiService.signOut().subscribe({ error: () => undefined });
    this.localStorageService.clearAuth();
    this.hydrateAuthState();
    void this.router.navigate(['/login']);
  }

  private hydrateAuthState(): void {
    this.isLoggedIn = this.localStorageService.hasNonEmptyItem('accessToken');
    const userInfo = this.localStorageService.getItem<StoredUserInfo>('userInfo');
    const firstName = (userInfo?.firstname ?? '').trim();
    const lastName = (userInfo?.lastname ?? '').trim();
    this.userName = `${firstName} ${lastName}`.trim();
    this.userInitial = (this.userName || 'S').charAt(0).toUpperCase();
  }
}
