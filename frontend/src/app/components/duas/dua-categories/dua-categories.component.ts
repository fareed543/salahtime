import { Component, OnDestroy, OnInit } from '@angular/core';
import { Capacitor } from '@capacitor/core';
import { Router } from '@angular/router';
import { Subject, takeUntil } from 'rxjs';
import { LocalStorageService } from 'src/app/services/local-storage.service';
import { AppTranslateService } from 'src/app/services/translate.service';
import { DuaCategory, DuaEntry, DuaLanguage } from '../models/dua.model';
import { DuaDataService } from '../services/dua-data.service';

interface DuaDetailState {
  completed: boolean;
  favorite: boolean;
  note: string;
}

interface SavedDuaItem {
  category: DuaCategory;
  dua: DuaEntry;
  state: DuaDetailState;
}

interface MyDuaSection {
  key: 'checked' | 'favorites' | 'notes' | 'highlights';
  items: SavedDuaItem[];
}

@Component({
  selector: 'app-dua-categories',
  templateUrl: './dua-categories.component.html',
  styleUrls: ['./dua-categories.component.scss', '../duas-native.scss']
})
export class DuaCategoriesComponent implements OnInit, OnDestroy {
  /** CR-032: the Android app uses the new Duas layout (prototype s-duas). */
  readonly isNativeApp = Capacitor.isNativePlatform();
  categories: DuaCategory[] = [];
  filteredCategories: DuaCategory[] = [];
  activeTab: 'categories' | 'my-duas' = 'categories';
  openMyDuaSection: MyDuaSection['key'] | null = null;
  myDuaSections: MyDuaSection[] = [
    { key: 'checked', items: [] },
    { key: 'favorites', items: [] },
    { key: 'notes', items: [] },
    { key: 'highlights', items: [] }
  ];
  private readonly destroy$ = new Subject<void>();
  private currentLanguage = 'en';

  constructor(
    private duaDataService: DuaDataService,
    private router: Router,
    private localStorageService: LocalStorageService,
    private i18n: AppTranslateService
  ) {}

  ngOnInit(): void {
    this.currentLanguage = this.i18n.current();
    this.i18n.currentLang$
      .pipe(takeUntil(this.destroy$))
      .subscribe((lang) => {
        this.currentLanguage = lang;
      });

    // Resolved categories: in duas.json only "all" holds full entries, the others list dua ids.
    this.duaDataService.getCategories().subscribe((categories) => {
      this.categories = categories;
      this.filteredCategories = [...this.categories];
      this.refreshMyDuas();
    });
  }

  ngOnDestroy(): void {
    this.destroy$.next();
    this.destroy$.complete();
  }

  getChapterCount(category: DuaCategory): number {
    return category.duas.length;
  }

  getDisplayCategoryTitle(category: DuaCategory): string {
    return this.duaDataService.getCategoryTitle(category);
  }

  getSectionTitle(sectionKey: MyDuaSection['key']): string {
    return this.i18n.translateWithParams(`DUA_PAGE.SECTIONS.${sectionKey.toUpperCase()}`, {});
  }

  getDisplayDuaTitle(dua: DuaEntry): string {
    return dua.localized?.[this.currentLanguage as DuaLanguage]?.title ?? dua.title;
  }

  getEmptySectionMessage(sectionKey: MyDuaSection['key']): string {
    return this.i18n.translateWithParams('DUA_PAGE.EMPTY_SECTION', { section: this.getSectionTitle(sectionKey) });
  }

  trackBySlug(_: number, category: DuaCategory): string {
    return category.slug;
  }

  setActiveTab(tab: 'categories' | 'my-duas'): void {
    this.activeTab = tab;

    if (tab === 'my-duas') {
      this.refreshMyDuas();
    } else {
      this.openMyDuaSection = null;
    }
  }

  toggleMyDuaSection(sectionKey: MyDuaSection['key']): void {
    this.openMyDuaSection = this.openMyDuaSection === sectionKey ? null : sectionKey;
  }

  getSectionCount(sectionKey: MyDuaSection['key']): number {
    return this.myDuaSections.find((section) => section.key === sectionKey)?.items.length ?? 0;
  }

  openSavedDua(item: SavedDuaItem): void {
    void this.router.navigate(['/duas', item.category.slug, item.dua.id]);
  }

  private refreshMyDuas(): void {
    // State is saved per category + dua (the detail page's key), so a dua opened from "All"
    // or another category is checked there too. Specific categories come first; "all" last.
    const ordered = [
      ...this.categories.filter((category) => category.slug !== 'all'),
      ...this.categories.filter((category) => category.slug === 'all')
    ];
    const savedItems = ordered.flatMap((category) =>
      category.duas.map((dua) => ({
        category,
        dua,
        state: this.getDuaState(category.slug, dua.id)
      }))
    );

    this.myDuaSections = [
      {
        key: 'checked',
        items: this.uniqueByDua(savedItems.filter((item) => item.state.completed))
      },
      {
        key: 'favorites',
        items: this.uniqueByDua(savedItems.filter((item) => item.state.favorite))
      },
      {
        key: 'notes',
        items: this.uniqueByDua(savedItems.filter((item) => !!item.state.note))
      },
      {
        key: 'highlights',
        items: []
      }
    ];
  }

  private uniqueByDua(items: SavedDuaItem[]): SavedDuaItem[] {
    const seen = new Set<number>();
    return items.filter((item) => !seen.has(item.dua.id) && !!seen.add(item.dua.id));
  }

  private getDuaState(categorySlug: string, duaId: number): DuaDetailState {
    return this.localStorageService.getItem<DuaDetailState>(`dua-detail-${categorySlug}-${duaId}`) ?? {
      completed: false,
      favorite: false,
      note: ''
    };
  }
}
