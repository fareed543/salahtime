import { ComponentFixture, TestBed } from '@angular/core/testing';
import { COMMON_TEST_IMPORTS, SHALLOW_TEST_SCHEMAS } from '../../../../testing/common-test-imports';

import { CurrentTimeComponent } from './current-time.component';

describe('CurrentTimeComponent', () => {
  let component: CurrentTimeComponent;
  let fixture: ComponentFixture<CurrentTimeComponent>;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: COMMON_TEST_IMPORTS,
      declarations: [CurrentTimeComponent],
      schemas: SHALLOW_TEST_SCHEMAS
    });
    fixture = TestBed.createComponent(CurrentTimeComponent);
    component = fixture.componentInstance;
    fixture.detectChanges();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });

  it('treats the time before today\'s first window as last night\'s Isha (CR-032 hero after midnight)', () => {
    const now = Date.now();
    const at = (h: number) => new Date(now + h * 3600000);
    const times = {
      fajr: { start: at(2), end: at(3), type: 'farz', icon: 'bi-sunrise', color: '' },
      isha: { start: at(14), end: at(26), type: 'farz', icon: 'bi-moon-fill', color: '' }
    } as any;

    const current = component.getCurrentSalah(times);

    expect(current.key).toBe('isha');
    expect(current.end?.getTime()).toBe(at(2).getTime());
    expect(current.start?.getTime()).toBe(at(14).getTime() - 24 * 3600000);
  });
});
