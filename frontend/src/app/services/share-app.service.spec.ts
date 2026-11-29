import { ShareAppService } from './share-app.service';
import { playStoreLink } from 'src/app/utils/play-store-link';

describe('NF-031 share app', () => {
  const notify = jasmine.createSpyObj('NotifyService', ['success', 'error']);
  const i18n = { translateWithParams: (key: string) => key } as any;
  let service: ShareAppService;

  const setShare = (fn: unknown) => Object.defineProperty(navigator, 'share', { value: fn, configurable: true, writable: true });
  afterEach(() => { delete (navigator as any).share; });

  beforeEach(() => {
    notify.success.calls.reset();
    notify.error.calls.reset();
    service = new ShareAppService(notify, i18n);
  });

  it('keeps the website source by default for existing Play links', () => {
    expect(decodeURIComponent(playStoreLink('header', '/zikar'))).toContain('utm_source=website&utm_medium=header&utm_campaign=zikar');
  });

  it('tags app invites as app / share / placement', () => {
    const url = service.inviteUrl('menu', true);
    expect(url).toContain('id=com.wallet.salahtime');
    expect(decodeURIComponent(url)).toContain('utm_source=app&utm_medium=share&utm_campaign=menu');
  });

  it('tags website invites as website / share / placement', () => {
    expect(decodeURIComponent(service.inviteUrl('home', false))).toContain('utm_source=website&utm_medium=share&utm_campaign=home');
  });

  it('uses the Web Share API on the website with the invite text and link', async () => {
    const shareSpy = jasmine.createSpy('share').and.resolveTo();
    setShare(shareSpy);
    expect(await service.share('menu')).toBeTrue();
    const arg = shareSpy.calls.mostRecent().args[0];
    expect(arg.text).toBe('SHARE_APP.MESSAGE');
    expect(decodeURIComponent(arg.url)).toContain('utm_medium=share&utm_campaign=menu');
    expect(notify.error).not.toHaveBeenCalled();
  });

  it('copies the invite when the browser refuses Web Share', async () => {
    setShare(jasmine.createSpy('share').and.rejectWith(Object.assign(new Error('denied'), { name: 'NotAllowedError' })));
    const write = spyOn(navigator.clipboard, 'writeText').and.resolveTo();
    expect(await service.share('menu')).toBeTrue();
    expect(write.calls.mostRecent().args[0]).toContain('SHARE_APP.MESSAGE\nhttps://play.google.com/');
    expect(notify.success).toHaveBeenCalledWith('SHARE_APP.COPIED');
    expect(notify.error).not.toHaveBeenCalled();
  });

  it('stays quiet when the user closes the share sheet', async () => {
    const abort = Object.assign(new Error('closed'), { name: 'AbortError' });
    setShare(jasmine.createSpy('share').and.rejectWith(abort));
    expect(await service.share('home')).toBeFalse();
    expect(notify.error).not.toHaveBeenCalled();
  });
});
