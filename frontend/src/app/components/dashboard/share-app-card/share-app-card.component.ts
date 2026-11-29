import { CommonModule } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { TranslateModule } from '@ngx-translate/core';
import { LocalStorageService } from 'src/app/services/local-storage.service';
import { ShareAppService } from 'src/app/services/share-app.service';

export const SHARE_CARD_HIDDEN_KEY = 'shareAppCardHiddenAt';
const SHOW_AGAIN_DAYS = 30;

/**
 * NF-031: Home card "Invite friends to SalahTime". Share opens the share sheet; after a share or
 * "Not now" the card stays hidden for 30 days. The side menu item is always available.
 */
@Component({
  selector: 'app-share-app-card',
  standalone: true,
  imports: [CommonModule, TranslateModule],
  template: `
    <section class="share-card mb-3" *ngIf="visible" role="group" [attr.aria-label]="'SHARE_APP.CARD_TITLE' | translate">
      <span class="share-card-icon" aria-hidden="true"><i class="bi bi-share"></i></span>
      <div class="share-card-copy">
        <h2 class="share-card-title">{{ 'SHARE_APP.CARD_TITLE' | translate }}</h2>
        <p class="share-card-text">{{ 'SHARE_APP.CARD_TEXT' | translate }}</p>
        <div class="share-card-actions">
          <button type="button" class="btn btn-sm btn-theme" [disabled]="busy" (click)="shareNow()">
            <i class="bi bi-share me-1" aria-hidden="true"></i>{{ 'SHARE_APP.SHARE' | translate }}
          </button>
          <button type="button" class="btn btn-sm btn-link" (click)="notNow()">{{ 'SHARE_APP.NOT_NOW' | translate }}</button>
        </div>
      </div>
    </section>
  `,
  styles: [`
    .share-card { display: flex; gap: 0.75rem; padding: 0.875rem 1rem; border-radius: 1rem; background: #fff; box-shadow: 0 0.25rem 1rem rgba(14, 52, 44, 0.08); }
    .share-card-icon { flex: 0 0 2.5rem; width: 2.5rem; height: 2.5rem; display: grid; place-items: center; border-radius: 50%; background: rgba(17, 116, 99, 0.12); color: #117463; font-size: 1.1rem; }
    .share-card-copy { min-width: 0; }
    .share-card-title { margin: 0 0 0.2rem; font-size: 1rem; font-weight: 700; }
    .share-card-text { margin: 0 0 0.5rem; font-size: 0.875rem; color: #5f7470; }
    .share-card-actions { display: flex; flex-wrap: wrap; gap: 0.25rem; align-items: center; }
  `]
})
export class ShareAppCardComponent implements OnInit {
  visible = false;
  busy = false;

  constructor(private shareApp: ShareAppService, private storage: LocalStorageService) {}

  ngOnInit(): void {
    this.visible = !this.recentlyHidden();
  }

  async shareNow(): Promise<void> {
    this.busy = true;
    const shared = await this.shareApp.share('home');
    this.busy = false;
    if (shared) {
      this.hide();
    }
  }

  notNow(): void {
    this.hide();
  }

  private hide(): void {
    this.visible = false;
    try {
      this.storage.setItem(SHARE_CARD_HIDDEN_KEY, String(Date.now()));
    } catch {}
  }

  private recentlyHidden(): boolean {
    try {
      const at = Number(this.storage.getRawItem(SHARE_CARD_HIDDEN_KEY) ?? 0);
      return at > 0 && Date.now() - at < SHOW_AGAIN_DAYS * 86400000;
    } catch {
      return false;
    }
  }
}
