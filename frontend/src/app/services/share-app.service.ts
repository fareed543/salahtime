import { environment } from 'src/environments/environment';
import { Injectable } from '@angular/core';
import { Capacitor } from '@capacitor/core';
import { Share } from '@capacitor/share';
import { playStoreLink } from 'src/app/utils/play-store-link';
import { isShareCancelled } from 'src/app/shared/share-cancelled';
import { NotifyService } from './notify.service';
import { AppTranslateService } from './translate.service';

/** Where the share was started; becomes the Play referrer campaign. */
export type ShareAppPlacement = 'menu' | 'home';

/**
 * NF-031: "Share SalahTime with friends". Android: the system share sheet; website: the Web
 * Share API; otherwise the invite is copied to the clipboard (WhatsApp as the last resort).
 * The message carries only the Play Store link, tagged utm_medium=share so Play Console counts
 * installs that came from friends.
 */
@Injectable({ providedIn: 'root' })
export class ShareAppService {
  constructor(private notify: NotifyService, private i18n: AppTranslateService) {}

  /** The Play Store link for an invite started at `placement`. */
  inviteUrl(placement: ShareAppPlacement, native = Capacitor.isNativePlatform()): string {
    // NF-031 AC-4: both app and website invites are tagged utm_medium=share, campaign = placement.
    const referrer = `utm_source=${native ? 'app' : 'website'}&utm_medium=share&utm_campaign=${placement}`;
    if (native) {
      return `${environment.playStoreUrl}&referrer=${encodeURIComponent(referrer)}`;
    }
    return playStoreLink('share', `/${placement}`);
  }

  /** Resolves true when the invite was handed to a share target or copied. */
  async share(placement: ShareAppPlacement): Promise<boolean> {
    const native = Capacitor.isNativePlatform();
    const title = this.t('SHARE_APP.DIALOG_TITLE');
    const text = this.t('SHARE_APP.MESSAGE');
    const url = this.inviteUrl(placement, native);
    try {
      if (native) {
        await Share.share({ title, text, url, dialogTitle: title });
        return true;
      }
      if (typeof navigator !== 'undefined' && navigator.share) {
        await navigator.share({ title, text, url });
        return true;
      }
    } catch (error) {
      if (isShareCancelled(error)) {
        return false;
      }
      if (native) {
        this.notify.error(this.t('SHARE_APP.FAILED'));
        return false;
      }
      // Browsers that expose Web Share but refuse it (no share targets, desktop) fall back to copy.
    }
    return this.copyInvite(`${text}\n${url}`);
  }

  /** Copies the invite; WhatsApp when the clipboard is not available. */
  private async copyInvite(message: string): Promise<boolean> {
    try {
      if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
        await navigator.clipboard.writeText(message);
        this.notify.success(this.t('SHARE_APP.COPIED'));
        return true;
      }
    } catch {
      // Clipboard blocked: WhatsApp below.
    }
    window.open(`https://wa.me/?text=${encodeURIComponent(message)}`, '_blank', 'noopener');
    return true;
  }

  private t(key: string): string {
    return this.i18n.translateWithParams(key, {});
  }
}
