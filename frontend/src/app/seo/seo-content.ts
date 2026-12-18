// SEO text, metadata and schema for the indexable pages.
//
// Plain TypeScript with one import (config/country-defaults, itself import-free): the Angular app renders it at
// runtime, and tools/prerender-seo.js / generate-sitemap.js load the same file at build time (resolving that one
// import) to write each page's static HTML, so crawlers that don't run JavaScript see exactly what the app shows.
import { countryDefaults } from '../config/country-defaults';

/** CR-027: short names of the calculation methods used in page text. */
const METHOD_NAMES: Record<string, string> = {
  karachi: 'University of Islamic Sciences, Karachi method',
  mwl: 'Muslim World League method',
  isna: 'ISNA method',
  makkah: 'Umm al-Qura (Makkah) method',
  gulf: 'Gulf region method',
  kuwait: 'Kuwait method',
  qatar: 'Qatar method',
  egypt: 'Egyptian General Authority of Survey method',
  diyanet: 'Diyanet (Türkiye) method',
  jakim: 'JAKIM (Malaysia) method',
  muis: 'MUIS (Singapore) method',
};

/** CR-027: "the Karachi method and Hanafi Asr" for the city's country (India's defaults when unknown). */
export function cityMethodText(city: { country?: string | null } | null): string {
  const defaults = countryDefaults(city?.country) ?? countryDefaults('india');
  const method = METHOD_NAMES[defaults?.method ?? 'karachi'] ?? 'Karachi method';
  return `the ${method} and ${defaults?.madhab === 'Shafii' ? "Shafi'i" : 'Hanafi'} Asr`;
}

/** Short form for a page footnote: "University of Islamic Sciences, Karachi method, Hanafi Asr". */
export function cityMethodNote(city: { country?: string | null } | null): string {
  const text = cityMethodText(city).replace(/^the /, '').replace(' and ', ', ');
  return text.charAt(0).toUpperCase() + text.slice(1);
}

export const SITE_URL = 'https://salah-times.in';

export interface SeoCity {
  city: string;
  state?: string;
  country?: string;
  coordinates?: { latitude: number; longitude: number };
}

export interface FaqItem {
  question: string;
  answer: string;
}

export interface PageMeta {
  title: string;
  description: string;
  url: string;
}

export function citySlug(value: string): string {
  return value
    .toLowerCase()
    .normalize('NFKD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/(^-|-$)/g, '');
}

export function cityRoute(city: SeoCity): string[] {
  const country = citySlug(city.country ?? '');
  return country
    ? ['/namaz-timings', country, citySlug(city.city)]
    : ['/namaz-timings', citySlug(city.city)];
}

// ---------------------------------------------------------------- /namaz-timings and city pages

export function cityLocationName(city: SeoCity | null): string {
  return city ? city.city : 'your city';
}

export function cityLocationContext(city: SeoCity | null): string {
  if (!city) {
    return 'supported cities across India';
  }

  const parts = [city.state, city.country].filter(Boolean);
  return parts.length ? `${city.city}, ${parts.join(', ')}` : city.city;
}

const KAABA = { latitude: 21.4225, longitude: 39.8262 };
const COMPASS = ['north', 'north-north-east', 'north-east', 'east-north-east', 'east', 'east-south-east', 'south-east', 'south-south-east', 'south', 'south-south-west', 'south-west', 'west-south-west', 'west', 'west-north-west', 'north-west', 'north-north-west'];

/** "Qibla from Hyderabad is about 258° (west-south-west), and Makkah is about 11,000 km away." Null without coordinates. */
export function qiblaSummary(city: SeoCity | null): string | null {
  const c = city?.coordinates;
  if (!city || !c) {
    return null;
  }
  const rad = (deg: number) => (deg * Math.PI) / 180;
  const lat1 = rad(c.latitude);
  const lat2 = rad(KAABA.latitude);
  const dLon = rad(KAABA.longitude - c.longitude);
  const bearing = (Math.atan2(Math.sin(dLon) * Math.cos(lat2), Math.cos(lat1) * Math.sin(lat2) - Math.sin(lat1) * Math.cos(lat2) * Math.cos(dLon)) * 180 / Math.PI + 360) % 360;
  const a = Math.sin((lat2 - lat1) / 2) ** 2 + Math.cos(lat1) * Math.cos(lat2) * Math.sin(dLon / 2) ** 2;
  const km = Math.round(2 * 6371 * Math.asin(Math.sqrt(a)));
  const point = COMPASS[Math.round(bearing / 22.5) % 16];
  return `Qibla from ${city.city} is about ${Math.round(bearing)}° (${point}), and Makkah is about ${km.toLocaleString('en-US')} km away.`;
}

export function cityIntroTitle(city: SeoCity | null): string {
  return city
    ? `Prayer Times in ${city.city} Today`
    : 'Prayer Times Today, Namaz Timing and Azan Time in India';
}

export function cityIntroDescription(city: SeoCity | null): string {
  return city
    ? `Check today's Fajr, Dhuhr, Asr, Maghrib and Isha prayer times in ${cityLocationContext(city)}, plus Ishraq, Chasht, Zawal and Tahajjud timings.`
    : 'Check today\'s Islamic prayer times, namaz timing and azan time across Indian cities, including Fajr, Dhuhr, Asr, Maghrib and Isha.';
}

export function cityPageMeta(city: SeoCity | null, times?: Partial<Record<FarzKey, string>> | null): PageMeta {
  const where = city ? [city.city, city.state, city.country].filter(Boolean).join(', ') : '';
  const timesText = times ? farzTimesText(times) : '';
  return {
    url: city ? `${SITE_URL}${cityRoute(city).join('/')}` : `${SITE_URL}/namaz-timings`,
    title: city
      ? cityPageTitle(city)
      : 'Prayer Times Today: Namaz and Azan Timings | SalahTime',
    description: city
      ? timesText
        ? `Prayer times today in ${where}: ${timesText}. Plus Ishraq, Chasht, Zawal and Tahajjud timings.`
        : `Check today's Fajr, Dhuhr, Asr, Maghrib and Isha prayer times in ${where}, plus Ishraq, Chasht, Zawal and Tahajjud timings.`
      : 'Today\'s Fajr, Dhuhr, Asr, Maghrib and Isha prayer times in India, plus Ishraq, Chasht, Zawal and Tahajjud. Choose your city for exact times.'
  };
}

/**
 * CR-035: US and UK city titles name the state, as searchers type "dallas texas" or "silver spring md".
 * Falls back to the city alone when the state would push the title past 60 characters.
 */
export function cityPageTitle(city: SeoCity): string {
  const withState = city.state && (city.country === 'United States' || city.country === 'United Kingdom');
  const candidate = `Prayer Times in ${city.city}${withState ? `, ${city.state}` : ''} Today | SalahTime`;
  if (withState) return candidate.length <= 60 ? candidate : `Prayer Times in ${city.city} Today | SalahTime`;
  return `Prayer Times in ${city.city} Today: Fajr, Dhuhr, Asr, Maghrib, Isha | SalahTime`;
}

export function cityPageSchema(city: SeoCity | null): object {
  const { title, description, url } = cityPageMeta(city);
  return {
    '@context': 'https://schema.org',
    '@graph': [
      {
        '@type': 'WebPage',
        name: title,
        description,
        url,
        about: city
          ? {
            '@type': 'City',
            name: city.city,
            containedInPlace: {
              '@type': 'Country',
              name: city.country
            }
          }
          : {
            '@type': 'Thing',
            name: 'Islamic prayer times in India'
          },
        breadcrumb: {
          '@type': 'BreadcrumbList',
          itemListElement: city
            ? [
              {
                '@type': 'ListItem',
                position: 1,
                name: 'Prayer Times',
                item: `${SITE_URL}/namaz-timings`
              },
              {
                '@type': 'ListItem',
                position: 2,
                name: city.city,
                item: url
              }
            ]
            : [
              {
                '@type': 'ListItem',
                position: 1,
                name: 'Prayer Times',
                item: url
              }
            ]
        }
      }
    ]
  };
}

export function faqPageSchema(items: FaqItem[]): object {
  return {
    '@type': 'FAQPage',
    mainEntity: items.map(item => ({
      '@type': 'Question',
      name: item.question,
      acceptedAnswer: { '@type': 'Answer', text: item.answer }
    }))
  };
}

// ---------------------------------------------------------------- country pages

export function countryPageMeta(country: string): PageMeta & { heading: string } {
  const heading = `Prayer times in cities of ${country}`;
  return {
    heading,
    title: `${heading} | SalahTime`,
    description: `Browse cities in ${country} for today's Fajr, Dhuhr, Asr, Maghrib and Isha prayer times.`,
    url: `${SITE_URL}/namaz-timings/${citySlug(country)}`
  };
}

// ---------------------------------------------------------------- homepage

export const HOME_INTRO_TITLE = 'Daily namaz timing for your city';

export const HOME_INTRO_PARAGRAPHS = [
  'SalahTime shows today\'s five daily prayer times (Fajr, Dhuhr, Asr, Maghrib and Isha) along with sunrise, '
    + 'Ishraq, Chasht, Zawal and Tahajjud. Times are calculated from your location, your chosen calculation method '
    + 'and madhab, and any offsets you set, so you can line them up with the masjid timetable you follow.',
  'Search for a city above or allow location access to see the current and next prayer, with the Hijri date '
    + 'and azan reminders.'
];

export const HOME_TOOL_LINKS: Array<{ route: string; title: string; description: string }> = [
  { route: '/namaz-timings', title: 'Prayer times today', description: 'Fajr, Dhuhr, Asr, Maghrib and Isha for your city, plus Ishraq, Chasht, Zawal and Tahajjud.' },
  { route: '/salah-calendar', title: 'Salah calendar', description: 'Monthly namaz timetable with Gregorian and Hijri dates.' },
  { route: '/sehri-iftar', title: 'Sehri and Iftar times', description: 'Daily Sehri end and Iftar times for Ramadan and voluntary fasts.' },
  { route: '/qibla-direction', title: 'Qibla direction', description: 'Find the direction of the Kaaba from where you are.' },
  { route: '/duas', title: 'Duas', description: 'Everyday duas with Arabic text, transliteration and meaning.' },
  { route: '/zikar', title: 'Zikar and tasbih', description: 'A digital tasbih counter for your daily adhkar.' },
  { route: '/shorts', title: 'Sunnah Shorts', description: 'One Sunnah of the Prophet ﷺ per card, with its hadith reference.' },
  { route: '/masjid', title: 'Masjid jamat timings', description: 'Daily jamat and azan times, photos and facilities of masjids near you.' }
];

// Static so the homepage always links to city pages, even before a location is chosen.
export const HOME_POPULAR_CITIES: Array<{ city: string; state: string }> = [
  { city: 'Hyderabad', state: 'Telangana' },
  { city: 'Bengaluru', state: 'Karnataka' },
  { city: 'Mumbai', state: 'Maharashtra' },
  { city: 'New Delhi', state: 'Delhi' },
  { city: 'Chennai', state: 'Tamil Nadu' },
  { city: 'Kolkata', state: 'West Bengal' },
  { city: 'Lucknow', state: 'Uttar Pradesh' },
  { city: 'Pune', state: 'Maharashtra' },
  { city: 'Kanpur', state: 'Uttar Pradesh' },
  { city: 'Bhopal', state: 'Madhya Pradesh' },
  { city: 'Ahmedabad', state: 'Gujarat' },
  { city: 'Jaipur', state: 'Rajasthan' },
  { city: 'Patna', state: 'Bihar' },
  { city: 'Srinagar', state: 'Jammu & Kashmir' },
  { city: 'Aligarh', state: 'Uttar Pradesh' },
  { city: 'Moradabad', state: 'Uttar Pradesh' },
  { city: 'Malappuram', state: 'Kerala' },
  { city: 'Kozhikode', state: 'Kerala' },
  { city: 'Aurangabad', state: 'Maharashtra' },
  { city: 'Nagpur', state: 'Maharashtra' },
  { city: 'Surat', state: 'Gujarat' },
  { city: 'Indore', state: 'Madhya Pradesh' },
  { city: 'Varanasi', state: 'Uttar Pradesh' },
  { city: 'Bareilly', state: 'Uttar Pradesh' },
  { city: 'Meerut', state: 'Uttar Pradesh' },
  { city: 'Rampur', state: 'Uttar Pradesh' },
  { city: 'Mysuru', state: 'Karnataka' },
  { city: 'Kurnool', state: 'Andhra Pradesh' },
  { city: 'Visakhapatnam', state: 'Andhra Pradesh' },
  { city: 'Guntur', state: 'Andhra Pradesh' }
];

export const HOME_FAQ_ITEMS: FaqItem[] = [
  {
    question: 'How many rakat are in Fajr prayer?',
    answer: 'Fajr prayer has 2 Sunnah rakat followed by 2 Fard rakat.'
  },
  {
    question: 'How many rakat are in Zuhr namaz?',
    answer: 'Zuhr namaz commonly includes 4 Sunnah, 4 Fard, 2 Sunnah and optional nafl prayers.'
  },
  {
    question: 'How many rakats are in Maghrib salah?',
    answer: 'Maghrib salah includes 3 Fard rakat, followed by 2 Sunnah and optional nafl prayers according to personal practice.'
  }
];

// ---------------------------------------------------------------- masjid pages
// Public page per masjid at /masjid/<city>/<name> (slugs are made by the API, MasjidSlug.php).

export interface SeoMasjid {
  name: string;
  /** e.g. "/masjid/hyderabad/masjid-e-noor" */
  publicPath: string;
  address?: string | null;
  location?: string | null;
  area?: string | null;
  city?: string | null;
  state?: string | null;
  pincode?: string | null;
  country?: string | null;
  madhab?: string | null;
  contact?: string | null;
  timings?: Array<{ salah: string; azan?: string | null; jamat?: string | null }>;
  images?: Array<{ url: string }>;
}

export const MASJID_LIST_PATH = '/masjid';

function masjidPlace(masjid: SeoMasjid): string {
  return [masjid.area, masjid.city].filter((part, index, all) => !!part && all.indexOf(part) === index).join(', ');
}

/** One-line address: street, area, city, state, pincode, country (no repeats). */
export function masjidAddress(masjid: SeoMasjid): string {
  return [masjid.location || masjid.address, masjid.area, masjid.city, masjid.state, masjid.pincode, masjid.country]
    .map(part => String(part ?? '').trim())
    .filter((part, index, all) => !!part && all.indexOf(part) === index)
    .join(', ');
}

export function masjidPageMeta(masjid: SeoMasjid): PageMeta {
  const place = masjidPlace(masjid);
  const jamats = (masjid.timings ?? [])
    .filter(timing => timing.jamat)
    .map(timing => `${timing.salah} ${timing.jamat}`)
    .slice(0, 5)
    .join(', ');
  return {
    url: `${SITE_URL}${masjid.publicPath}`,
    title: `${masjid.name}${masjid.city ? `, ${masjid.city}` : ''} Namaz & Jamat Timings | SalahTime`,
    description: jamats
      ? `Jamat and azan timings at ${masjid.name}${place ? `, ${place}` : ''}: ${jamats}. Address, facilities and photos.`
      : `Salah jamat and azan timings, address, facilities and photos for ${masjid.name}${place ? `, ${place}` : ''}.`
  };
}

/** Visible intro under the masjid name, also used for crawlers. */
export function masjidIntro(masjid: SeoMasjid): string {
  const place = masjidPlace(masjid);
  const madhab = masjid.madhab === 'hanafi' ? 'Hanafi ' : masjid.madhab === 'shafi' ? "Shafi'i " : '';
  return `${masjid.name} is a ${madhab}masjid${place ? ` in ${place}` : ''}. `
    + 'See its daily azan and jamat times for Fajr, Dhuhr, Asr, Maghrib, Isha and Juma, kept up to date by the masjid.';
}

export function masjidPageSchema(masjid: SeoMasjid): object {
  const { title, description, url } = masjidPageMeta(masjid);
  const mosque: Record<string, unknown> = {
    '@type': 'Mosque',
    '@id': `${url}#mosque`,
    name: masjid.name,
    url,
    address: {
      '@type': 'PostalAddress',
      streetAddress: masjid.location || masjid.address || undefined,
      addressLocality: masjid.city || masjid.area || undefined,
      addressRegion: masjid.state || undefined,
      postalCode: masjid.pincode || undefined,
      addressCountry: masjid.country || undefined
    }
  };
  if (masjid.contact) {
    mosque['telephone'] = masjid.contact;
  }
  if (masjid.images?.length) {
    mosque['image'] = masjid.images.map(image => image.url);
  }
  return {
    '@context': 'https://schema.org',
    '@graph': [
      mosque,
      {
        '@type': 'WebPage',
        name: title,
        description,
        url,
        about: { '@id': `${url}#mosque` },
        breadcrumb: {
          '@type': 'BreadcrumbList',
          itemListElement: [
            { '@type': 'ListItem', position: 1, name: 'Masjids', item: `${SITE_URL}${MASJID_LIST_PATH}` },
            { '@type': 'ListItem', position: 2, name: masjid.name, item: url }
          ]
        }
      }
    ]
  };
}

// ---------------------------------------------------------------- blog (NF-003)
// Community articles at /blog/<slug>, written by users and published after review.

export interface SeoBlogArticle {
  title: string;
  /** e.g. "/blog/how-to-pray-fajr-on-time" */
  path: string;
  metaTitle?: string | null;
  metaDescription?: string | null;
  excerpt?: string | null;
  coverImageUrl?: string | null;
  categoryLabel?: string | null;
  tags?: string[];
  language?: string | null;
  wordCount?: number;
  publishedAt?: string | null;
  updatedAt?: string | null;
  author: { name: string; path?: string | null };
}

export const BLOG_LIST_PATH = '/blog';

export const BLOG_LIST_META: PageMeta = {
  url: `${SITE_URL}${BLOG_LIST_PATH}`,
  title: 'Islamic Articles on Salah, Quran and Ramadan | SalahTime',
  description: 'Read articles by the SalahTime community on salah, Quran, duas, Ramadan and masjid life, each reviewed by our editors before it is published.'
};

export const BLOG_LIST_INTRO = 'Articles written by SalahTime readers about salah, the Quran, duas, Ramadan and life around the masjid. '
  + 'Every article is reviewed by our editors before it is published. Have something beneficial to share? Write an article and it may be published here.';

/** "2026-10-27 18:05:00" (API, India time) → ISO 8601 with offset, for schema dates. */
function blogIsoDate(value?: string | null): string | undefined {
  return value ? `${value.replace(' ', 'T')}+05:30` : undefined;
}

export function blogArticleMeta(article: SeoBlogArticle): PageMeta {
  const title = (article.metaTitle || article.title).trim();
  return {
    url: `${SITE_URL}${article.path}`,
    title: /salahtime/i.test(title) ? title : `${title} | SalahTime`,
    description: (article.metaDescription || article.excerpt || `${article.title} — an article by ${article.author.name} on SalahTime.`).trim()
  };
}

export function blogArticleSchema(article: SeoBlogArticle): object {
  const { description, url } = blogArticleMeta(article);
  const posting: Record<string, unknown> = {
    '@type': 'BlogPosting',
    '@id': `${url}#article`,
    headline: article.title.slice(0, 110),
    description,
    url,
    mainEntityOfPage: url,
    datePublished: blogIsoDate(article.publishedAt),
    dateModified: blogIsoDate(article.updatedAt || article.publishedAt),
    inLanguage: article.language || undefined,
    articleSection: article.categoryLabel || undefined,
    keywords: article.tags?.length ? article.tags.join(', ') : undefined,
    wordCount: article.wordCount || undefined,
    author: {
      '@type': 'Person',
      name: article.author.name,
      url: article.author.path ? `${SITE_URL}${article.author.path}` : undefined
    },
    publisher: { '@type': 'Organization', name: 'SalahTime', url: SITE_URL }
  };
  if (article.coverImageUrl) {
    posting['image'] = [article.coverImageUrl];
  }
  return {
    '@context': 'https://schema.org',
    '@graph': [
      posting,
      {
        '@type': 'BreadcrumbList',
        itemListElement: [
          { '@type': 'ListItem', position: 1, name: 'Blog', item: `${SITE_URL}${BLOG_LIST_PATH}` },
          { '@type': 'ListItem', position: 2, name: article.title, item: url }
        ]
      }
    ]
  };
}

export function blogAuthorMeta(author: { name: string; path: string }, articleCount: number): PageMeta {
  return {
    url: `${SITE_URL}${author.path}`,
    title: `${author.name}: Articles on SalahTime | SalahTime`,
    description: `${articleCount} ${articleCount === 1 ? 'article' : 'articles'} by ${author.name} on salah, Quran and Islamic life, published on the SalahTime community blog.`
  };
}

// ---------------------------------------------------------------- prayer pages (CR-006)
// One page per prayer at /<slug> (e.g. /asr-time) plus a version per popular city at
// /<slug>/<country>/<city>. Website only: nothing in the Android app links here.
// Times are passed in already formatted, so this file stays free of the calculation code.

export type PrayerPageKey = 'fajr' | 'dhuhr' | 'asr' | 'maghrib' | 'isha' | 'ishraq' | 'chast' | 'zawal' | 'tahajjud';
export type FarzKey = 'fajr' | 'dhuhr' | 'asr' | 'maghrib' | 'isha';

export interface PrayerPage {
  key: PrayerPageKey;
  slug: string;
  name: string;
  /** Other spellings people search for. */
  alsoCalled: string;
  kind: 'farz' | 'nafil' | 'makruh';
  /** Title of the page without a city, at most 60 characters with the suffix. */
  genericTitle: string;
  /** Item 3 (CTR proposals): meta description without a city, 120-160 characters. Optional, so pages without one keep the summary text. */
  genericDescription?: string;
  summary: string;
  about: string[];
}

/** A prayer's window today as clock text, e.g. { start: '4:12 PM', end: '5:45 PM' }. */
export interface PrayerWindowText {
  start: string;
  end: string;
}

export const PRAYER_PAGES: PrayerPage[] = [
  {
    key: 'fajr',
    slug: 'fajr-time',
    name: 'Fajr',
    alsoCalled: 'Fajr namaz, Subah Sadiq and Fajar',
    kind: 'farz',
    genericTitle: 'Fajr Time Today: Subah Sadiq and Namaz Timing | SalahTime',
    genericDescription: `Today's Fajr time in India starts at Subah Sadiq and ends at sunrise. Choose your city to see the exact Fajr start and end for today.`,
    summary: 'Fajr is the dawn prayer: 2 Sunnah and 2 Fard rakat, prayed between true dawn (Subah Sadiq) and sunrise.',
    about: [
      'Fajr is the first of the five daily farz prayers. Its time begins at true dawn, called Subah Sadiq, when '
        + 'light first spreads across the eastern horizon, and it ends at sunrise. Fajr has 2 Sunnah rakat, which '
        + 'the Prophet (peace be upon him) never left, followed by 2 Fard rakat.',
      'The start of Fajr depends on the angle of the sun below the horizon. SalahTime uses the University of '
        + 'Islamic Sciences, Karachi method (18°) by default, which most masjids in India and Pakistan follow. '
        + 'Sehri should end a few minutes before Fajr begins, so the same time matters when fasting.'
    ]
  },
  {
    key: 'dhuhr',
    slug: 'dhuhr-time',
    name: 'Dhuhr',
    alsoCalled: 'Zuhr, Zohar and Johar namaz',
    kind: 'farz',
    genericTitle: 'Dhuhr Time Today: Zuhr Namaz Timing in India | SalahTime',
    summary: 'Dhuhr (Zuhr) is the midday prayer: 4 Sunnah, 4 Fard and 2 Sunnah rakat, from just after Zawal until Asr.',
    about: [
      'Dhuhr, also written Zuhr or Zohar, is the second farz prayer of the day. It begins just after Zawal, '
        + 'when the sun passes its highest point and starts to decline, and lasts until the time of Asr. '
        + 'It is usually prayed as 4 Sunnah, 4 Fard and 2 Sunnah rakat.',
      'On Friday, Jumu’ah is prayed in congregation at the time of Dhuhr in place of the 4 Fard rakat. '
        + 'Masjids often set their jamat a while after Dhuhr begins, so check your local masjid for the '
        + 'jamat time and use this page for the start of the prayer window.'
    ]
  },
  {
    key: 'asr',
    slug: 'asr-time',
    name: 'Asr',
    alsoCalled: 'Asar and Asr namaz',
    kind: 'farz',
    genericTitle: 'Asr Time Today: Asar Namaz and Shadow Length | SalahTime',
    genericDescription: `Asr namaz time today in India: the afternoon prayer of 4 Fard rakat, from mid-afternoon until shortly before sunset. Choose your city for exact times.`,
    summary: 'Asr is the afternoon prayer of 4 Fard rakat, from mid-afternoon until shortly before sunset.',
    about: [
      'Asr is the afternoon farz prayer of 4 rakat. Its start depends on the length of shadows: in the Hanafi '
        + 'school Asr begins when an object’s shadow is twice its length (plus its noon shadow), while the '
        + 'Shafi’i, Maliki and Hanbali schools start it when the shadow equals the object’s length. That is why '
        + 'Hanafi Asr is usually 45 minutes to an hour later.',
      'SalahTime shows Hanafi Asr by default, which most masjids in India follow; switch the madhab in '
        + 'Settings to see the earlier time. Asr should not be delayed until the sun turns yellow just before '
        + 'sunset, which is a disliked (makruh) time.'
    ]
  },
  {
    key: 'maghrib',
    slug: 'maghrib-time',
    name: 'Maghrib',
    alsoCalled: 'Magrib and Maghrib namaz',
    kind: 'farz',
    genericTitle: 'Maghrib Time Today: Sunset Azan and Magrib Namaz | SalahTime',
    genericDescription: `Maghrib begins as soon as the sun has set. Choose your city to see today's Maghrib time and Magrib namaz timing across Indian cities.`,
    summary: 'Maghrib is the sunset prayer: 3 Fard and 2 Sunnah rakat, starting right after sunset.',
    about: [
      'Maghrib begins as soon as the sun has completely set and lasts until the red twilight leaves the sky. '
        + 'It is prayed as 3 Fard rakat followed by 2 Sunnah, and it is best prayed early in its time, which is why '
        + 'the azan for Maghrib is given straight after sunset.',
      'Iftar time during Ramadan is the same moment as the start of Maghrib. Because Maghrib depends only on '
        + 'sunset, it is the same in every calculation method and madhab.'
    ]
  },
  {
    key: 'isha',
    slug: 'isha-time',
    name: 'Isha',
    alsoCalled: 'Esha and Isha namaz',
    kind: 'farz',
    genericTitle: 'Isha Time Today: Isha Namaz Timing and Azan | SalahTime',
    genericDescription: `Isha namaz time today in India: the night prayer that starts after twilight ends and lasts until Fajr. Choose your city for today's exact Isha time.`,
    summary: 'Isha is the night prayer: 4 Fard, 2 Sunnah and 3 Witr rakat, from nightfall until Fajr.',
    about: [
      'Isha is the last farz prayer of the day. It begins when twilight has disappeared from the sky and '
        + 'remains valid until Fajr, though it is preferred before midnight. It is prayed as 4 Fard and 2 Sunnah '
        + 'rakat, followed by Witr (3 rakat in the Hanafi school).',
      'Like Fajr, the start of Isha depends on the sun’s angle below the horizon. SalahTime uses the Karachi '
        + 'method (18°) by default; you can choose another method in Settings to match your masjid.'
    ]
  },
  {
    key: 'ishraq',
    slug: 'ishraq-time',
    name: 'Ishraq',
    alsoCalled: 'Ishraq namaz and Ishraq nafl',
    kind: 'nafil',
    genericTitle: 'Ishraq Time Today: Ishraq Namaz Timing and Nafl | SalahTime',
    genericDescription: `Ishraq namaz time today in India: a voluntary prayer of 2 or 4 rakat, about 20 minutes after sunrise. Choose your city for today's Ishraq time.`,
    summary: 'Ishraq is a voluntary prayer of 2 or 4 rakat, prayed about 20 minutes after sunrise.',
    about: [
      'Ishraq is a nafl (voluntary) prayer offered after the sun has fully risen. Praying at the exact moment '
        + 'of sunrise is not allowed, so Ishraq begins about 15 to 20 minutes after sunrise. It is commonly prayed '
        + 'as 2 or 4 rakat.',
      'Many people stay in their place of prayer after Fajr, making dhikr until sunrise, and then pray Ishraq. '
        + 'SalahTime shows Ishraq from 20 minutes after sunrise, which leaves a safe margin after the disliked time.'
    ]
  },
  {
    key: 'chast',
    slug: 'chasht-time',
    name: 'Chasht',
    alsoCalled: 'Chast, Duha and Zuha namaz',
    kind: 'nafil',
    genericTitle: 'Chasht Time Today: Chasht Namaz Timing in India | SalahTime',
    summary: 'Chasht (Duha) is a voluntary forenoon prayer of 2 to 12 rakat, between Ishraq and Zawal.',
    about: [
      'Chasht, known in Arabic as Salat al-Duha, is a nafl prayer offered in the forenoon, when the sun has '
        + 'risen well above the horizon. It is usually prayed as 2, 4, 8 or up to 12 rakat.',
      'Its time runs from after Ishraq until shortly before Zawal. SalahTime shows the Chasht window from '
        + 'about 90 minutes after sunrise until 10 minutes before Dhuhr.'
    ]
  },
  {
    key: 'zawal',
    slug: 'zawal-time',
    name: 'Zawal',
    alsoCalled: 'Zawaal, Zawal waqt and solar noon',
    kind: 'makruh',
    genericTitle: 'Zawal Time Today: Makruh Time Before Dhuhr | SalahTime',
    genericDescription: `Zawal is the short time at solar noon when no prayer should be offered. Choose your city to see today's Zawal window before Dhuhr begins.`,
    summary: 'Zawal is the short time at solar noon when no prayer should be offered; Dhuhr starts right after it.',
    about: [
      'Zawal is the moment the sun reaches its highest point in the sky (solar noon). Offering any prayer during '
        + 'this short time is makruh (disliked), so it is one of the three times to avoid, along with sunrise and '
        + 'sunset.',
      'SalahTime shows Zawal as a window of a few minutes around solar noon. Once it has passed, the time of '
        + 'Dhuhr begins.'
    ]
  },
  {
    key: 'tahajjud',
    slug: 'tahajjud-time',
    name: 'Tahajjud',
    alsoCalled: 'Tahajjud namaz and Qiyam al-Layl',
    kind: 'nafil',
    genericTitle: 'Tahajjud Time Today: Namaz in the Last Third | SalahTime',
    genericDescription: `Tahajjud namaz time today: the voluntary night prayer in the last third of the night before Fajr. Choose your city to see its start and end.`,
    summary: 'Tahajjud is the voluntary night prayer, best in the last third of the night before Fajr.',
    about: [
      'Tahajjud is a nafl prayer offered at night after waking from sleep. It can be prayed any time after Isha, '
        + 'but the best time is the last third of the night, before Fajr. It is usually prayed in sets of 2 rakat, '
        + 'commonly 2 to 12 in total, followed by Witr for those who delay it.',
      'SalahTime works out the last third of the night from Maghrib to Fajr, and ends the window a little before '
        + 'Sehri so you have time to eat if you are fasting.'
    ]
  }
];

/** City shown on a prayer page when the visitor has no saved location. */
export const DEFAULT_PRAYER_PAGE_CITY: SeoCity = { city: 'New Delhi', state: 'Delhi', country: 'India' };

/** CR-027: main cities abroad that also get their own version of each prayer page ("Asr time in Karachi"). */
export const PRAYER_PAGE_CITIES_ABROAD: SeoCity[] = [
  { city: 'Karachi', state: 'Sindh', country: 'Pakistan' }, { city: 'Lahore', state: 'Punjab', country: 'Pakistan' },
  { city: 'Islamabad', state: 'Islamabad', country: 'Pakistan' }, { city: 'Rawalpindi', state: 'Punjab', country: 'Pakistan' },
  { city: 'Faisalabad', state: 'Punjab', country: 'Pakistan' }, { city: 'Peshawar', state: 'Khyber Pakhtunkhwa', country: 'Pakistan' },
  { city: 'Multan', state: 'Punjab', country: 'Pakistan' }, { city: 'Quetta', state: 'Balochistan', country: 'Pakistan' },
  { city: 'Dhaka', state: 'Dhaka Division', country: 'Bangladesh' }, { city: 'Chattogram', state: 'Chittagong', country: 'Bangladesh' },
  { city: 'Sylhet', state: 'Sylhet Division', country: 'Bangladesh' },
  { city: 'Riyadh', state: 'Riyadh Province', country: 'Saudi Arabia' }, { city: 'Jeddah', state: 'Makkah Province', country: 'Saudi Arabia' },
  { city: 'Makkah', state: 'Makkah Province', country: 'Saudi Arabia' }, { city: 'Madinah', state: 'Madinah Province', country: 'Saudi Arabia' },
  { city: 'Dammam', state: 'Eastern Province', country: 'Saudi Arabia' },
  { city: 'Dubai', state: 'Dubai', country: 'United Arab Emirates' }, { city: 'Abu Dhabi', state: 'Abu Dhabi', country: 'United Arab Emirates' },
  { city: 'Sharjah', state: 'Sharjah', country: 'United Arab Emirates' },
  { city: 'Doha', state: '', country: 'Qatar' }, { city: 'Kuwait City', state: '', country: 'Kuwait' },
  { city: 'Muscat', state: '', country: 'Oman' }, { city: 'Manama', state: '', country: 'Bahrain' },
  { city: 'London', state: 'England', country: 'United Kingdom' }, { city: 'Birmingham', state: 'England', country: 'United Kingdom' },
  { city: 'Manchester', state: 'England', country: 'United Kingdom' }, { city: 'Bradford', state: 'England', country: 'United Kingdom' },
  { city: 'Leicester', state: 'England', country: 'United Kingdom' },
  { city: 'New York City', state: 'New York', country: 'United States' }, { city: 'Chicago', state: 'Illinois', country: 'United States' },
  { city: 'Houston', state: 'Texas', country: 'United States' }, { city: 'Los Angeles', state: 'California', country: 'United States' },
  { city: 'Dallas', state: 'Texas', country: 'United States' },
  // CR-029: biggest Muslim-community cities added in the US / Canada (Mississauga already above)
  { city: 'Dearborn', state: 'Michigan', country: 'United States' }, { city: 'Brooklyn', state: 'New York', country: 'United States' },
  { city: 'Queens', state: 'New York', country: 'United States' },
  { city: 'Toronto', state: 'Ontario', country: 'Canada' }, { city: 'Mississauga', state: 'Ontario', country: 'Canada' },
  { city: 'Scarborough', state: 'Ontario', country: 'Canada' },
  { city: 'Kuala Lumpur', state: 'Kuala Lumpur', country: 'Malaysia' }, { city: 'Jakarta', state: '', country: 'Indonesia' },
  { city: 'Singapore', state: '', country: 'Singapore' }, { city: 'Istanbul', state: 'Istanbul', country: 'Türkiye' },
  { city: 'Cairo', state: '', country: 'Egypt' }, { city: 'Lagos', state: 'Lagos', country: 'Nigeria' },
  { city: 'Kano', state: 'Kano State', country: 'Nigeria' }, { city: 'Paris', state: '', country: 'France' },
];

/** CR-036: the top 300 cities in Muslim-populated countries by population (back-office data, GeoNames cities15000). Regenerate when the city data changes. */
const TOP_MUSLIM_POPULATION_CITIES: SeoCity[] = [
  { city: "Lagos", state: "Lagos", country: "Nigeria" },
  { city: "Lahore", state: "Punjab", country: "Pakistan" },
  { city: "Mumbai", state: "Maharashtra", country: "India" },
  { city: "Karachi", state: "Sindh", country: "Pakistan" },
  { city: "Dhaka", state: "Dhaka Division", country: "Bangladesh" },
  { city: "New York City", state: "New York", country: "United States" },
  { city: "Bengaluru", state: "Karnataka", country: "India" },
  { city: "Hyderabad", state: "Telangana", country: "India" },
  { city: "Ahmedabad", state: "Gujarat", country: "India" },
  { city: "Kano", state: "Kano State", country: "Nigeria" },
  { city: "Peshawar", state: "Khyber Pakhtunkhwa", country: "Pakistan" },
  { city: "Chennai", state: "Tamil Nadu", country: "India" },
  { city: "Kolkata", state: "West Bengal", country: "India" },
  { city: "Surat", state: "Gujarat", country: "India" },
  { city: "Riyadh", state: "Riyadh Province", country: "Saudi Arabia" },
  { city: "Chattogram", state: "Chittagong", country: "Bangladesh" },
  { city: "Los Angeles", state: "California", country: "United States" },
  { city: "Faisalabad", state: "Punjab", country: "Pakistan" },
  { city: "Ibadan", state: "Oyo State", country: "Nigeria" },
  { city: "Rawalpindi", state: "Punjab", country: "Pakistan" },
  { city: "Pune", state: "Maharashtra", country: "India" },
  { city: "Jaipur", state: "Rajasthan", country: "India" },
  { city: "Kanpur", state: "Uttar Pradesh", country: "India" },
  { city: "Brooklyn", state: "New York", country: "United States" },
  { city: "Abuja", state: "FCT", country: "Nigeria" },
  { city: "Gazipur", state: "Dhaka Division", country: "Bangladesh" },
  { city: "Chicago", state: "Illinois", country: "United States" },
  { city: "Bekasi", state: "West Java", country: "Indonesia" },
  { city: "Gujranwala", state: "Punjab", country: "Pakistan" },
  { city: "Lucknow", state: "Uttar Pradesh", country: "India" },
  { city: "Nagpur", state: "Maharashtra", country: "India" },
  { city: "Queens", state: "New York", country: "United States" },
  { city: "Houston", state: "Texas", country: "United States" },
  { city: "Multan", state: "Punjab", country: "Pakistan" },
  { city: "Depok", state: "West Java", country: "Indonesia" },
  { city: "Coimbatore", state: "Tamil Nadu", country: "India" },
  { city: "Port Harcourt", state: "Rivers State", country: "Nigeria" },
  { city: "Indore", state: "Madhya Pradesh", country: "India" },
  { city: "Tangerang", state: "Banten", country: "Indonesia" },
  { city: "Hyderabad", state: "Sindh", country: "Pakistan" },
  { city: "Kaduna", state: "Kaduna State", country: "Nigeria" },
  { city: "Vadodara", state: "Gujarat", country: "India" },
  { city: "Bhopal", state: "Madhya Pradesh", country: "India" },
  { city: "Benin City", state: "Edo State", country: "Nigeria" },
  { city: "Patna", state: "Bihar", country: "India" },
  { city: "Phoenix", state: "Arizona", country: "United States" },
  { city: "Ludhiana", state: "Punjab", country: "India" },
  { city: "Philadelphia", state: "Pennsylvania", country: "United States" },
  { city: "Quetta", state: "Balochistan", country: "Pakistan" },
  { city: "Onitsha", state: "Anambra", country: "Nigeria" },
  { city: "San Antonio", state: "Texas", country: "United States" },
  { city: "Khulna", state: "Khulna Division", country: "Bangladesh" },
  { city: "Nashik", state: "Maharashtra", country: "India" },
  { city: "Madurai", state: "Tamil Nadu", country: "India" },
  { city: "Kuala Lumpur", state: "Kuala Lumpur", country: "Malaysia" },
  { city: "Tirunelveli", state: "Tamil Nadu", country: "India" },
  { city: "Agra", state: "Uttar Pradesh", country: "India" },
  { city: "San Diego", state: "California", country: "United States" },
  { city: "Rajkot", state: "Gujarat", country: "India" },
  { city: "The Bronx", state: "New York", country: "United States" },
  { city: "Bannu", state: "Khyber Pakhtunkhwa", country: "Pakistan" },
  { city: "Jamshedpur", state: "Jharkhand", country: "India" },
  { city: "Dallas", state: "Texas", country: "United States" },
  { city: "Dammam", state: "Eastern Province", country: "Saudi Arabia" },
  { city: "Meerut", state: "Uttar Pradesh", country: "India" },
  { city: "Srinagar", state: "Jammu & Kashmir", country: "India" },
  { city: "Dhanbad", state: "Jharkhand", country: "India" },
  { city: "Aurangabad", state: "Maharashtra", country: "India" },
  { city: "Varanasi", state: "Uttar Pradesh", country: "India" },
  { city: "Aba", state: "Abia State", country: "Nigeria" },
  { city: "Amritsar", state: "Punjab", country: "India" },
  { city: "Vijayawada", state: "Andhra Pradesh", country: "India" },
  { city: "Ranchi", state: "Jharkhand", country: "India" },
  { city: "Maiduguri", state: "Borno State", country: "Nigeria" },
  { city: "Jabalpur", state: "Madhya Pradesh", country: "India" },
  { city: "Ilorin", state: "Kwara State", country: "Nigeria" },
  { city: "Prayagraj", state: "Uttar Pradesh", country: "India" },
  { city: "Visakhapatnam", state: "Andhra Pradesh", country: "India" },
  { city: "Jodhpur", state: "Rajasthan", country: "India" },
  { city: "Gwalior", state: "Madhya Pradesh", country: "India" },
  { city: "Sokoto", state: "Sokoto", country: "Nigeria" },
  { city: "Jos", state: "Plateau State", country: "Nigeria" },
  { city: "Rangpur", state: "Rangpur Division", country: "Bangladesh" },
  { city: "Raipur", state: "Chhattisgarh", country: "India" },
  { city: "Jacksonville", state: "Florida", country: "United States" },
  { city: "Fort Worth", state: "Texas", country: "United States" },
  { city: "Kota", state: "Rajasthan", country: "India" },
  { city: "San Jose", state: "California", country: "United States" },
  { city: "Zaria", state: "Kaduna State", country: "Nigeria" },
  { city: "Sargodha", state: "Punjab", country: "Pakistan" },
  { city: "Austin", state: "Texas", country: "United States" },
  { city: "Chandigarh", state: "Union Territory", country: "India" },
  { city: "Tirupur", state: "Tamil Nadu", country: "India" },
  { city: "Guwahati", state: "Assam", country: "India" },
  { city: "Enugu", state: "Enugu State", country: "Nigeria" },
  { city: "Mysuru", state: "Karnataka", country: "India" },
  { city: "Salem", state: "Tamil Nadu", country: "India" },
  { city: "Columbus", state: "Ohio", country: "United States" },
  { city: "Sialkot", state: "Punjab", country: "Pakistan" },
  { city: "Charlotte", state: "North Carolina", country: "United States" },
  { city: "Warri", state: "Delta", country: "Nigeria" },
  { city: "Bahawalpur", state: "Punjab", country: "Pakistan" },
  { city: "Indianapolis", state: "Indiana", country: "United States" },
  { city: "Bhubaneswar", state: "Odisha", country: "India" },
  { city: "North York", state: "Ontario", country: "Canada" },
  { city: "Jalandhar", state: "Punjab", country: "India" },
  { city: "Johor Bahru", state: "Johor", country: "Malaysia" },
  { city: "Arifwala", state: "Punjab", country: "Pakistan" },
  { city: "San Francisco", state: "California", country: "United States" },
  { city: "Petaling Jaya", state: "Selangor", country: "Malaysia" },
  { city: "Thiruvananthapuram", state: "Kerala", country: "India" },
  { city: "Seattle", state: "Washington", country: "United States" },
  { city: "Erzurum", state: "Erzurum", country: "Türkiye" },
  { city: "Rajshahi", state: "Rajshahi Division", country: "Bangladesh" },
  { city: "Dera Ismail Khan", state: "Khyber Pakhtunkhwa", country: "Pakistan" },
  { city: "Ipoh", state: "Perak", country: "Malaysia" },
  { city: "Aligarh", state: "Uttar Pradesh", country: "India" },
  { city: "Bareilly", state: "Uttar Pradesh", country: "India" },
  { city: "Buraidah", state: "Al Qassim Province", country: "Saudi Arabia" },
  { city: "Shah Alam", state: "Selangor", country: "Malaysia" },
  { city: "Oyo", state: "Oyo State", country: "Nigeria" },
  { city: "Abeokuta", state: "Ogun State", country: "Nigeria" },
  { city: "Akure", state: "Ondo State", country: "Nigeria" },
  { city: "Denver", state: "Colorado", country: "United States" },
  { city: "Muzaffarabad", state: "Azad Kashmir", country: "Pakistan" },
  { city: "Moradabad", state: "Uttar Pradesh", country: "India" },
  { city: "Subang Jaya", state: "Selangor", country: "Malaysia" },
  { city: "Warangal", state: "Telangana", country: "India" },
  { city: "Battagram", state: "Khyber Pakhtunkhwa", country: "Pakistan" },
  { city: "Bauchi", state: "Bauchi", country: "Nigeria" },
  { city: "Washington", state: "District of Columbia", country: "United States" },
  { city: "Nashville", state: "Tennessee", country: "United States" },
  { city: "Oklahoma City", state: "Oklahoma", country: "United States" },
  { city: "El Paso", state: "Texas", country: "United States" },
  { city: "Gorakhpur", state: "Uttar Pradesh", country: "India" },
  { city: "Guntur", state: "Andhra Pradesh", country: "India" },
  { city: "Katsina", state: "Katsina State", country: "Nigeria" },
  { city: "Tabuk", state: "Tabuk Province", country: "Saudi Arabia" },
  { city: "Boston", state: "Massachusetts", country: "United States" },
  { city: "Portland", state: "Oregon", country: "United States" },
  { city: "Detroit", state: "Michigan", country: "United States" },
  { city: "Osogbo", state: "Osun State", country: "Nigeria" },
  { city: "Bikaner", state: "Rajasthan", country: "India" },
  { city: "Las Vegas", state: "Nevada", country: "United States" },
  { city: "Comilla", state: "Chittagong", country: "Bangladesh" },
  { city: "Chunian", state: "Punjab", country: "Pakistan" },
  { city: "Kochi", state: "Kerala", country: "India" },
  { city: "Memphis", state: "Tennessee", country: "United States" },
  { city: "Scarborough", state: "Ontario", country: "Canada" },
  { city: "Louisville", state: "Kentucky", country: "United States" },
  { city: "Bhavnagar", state: "Gujarat", country: "India" },
  { city: "Islamabad", state: "Islamabad", country: "Pakistan" },
  { city: "Baltimore", state: "Maryland", country: "United States" },
  { city: "Malacca", state: "Melaka", country: "Malaysia" },
  { city: "Jammu", state: "Jammu and Kashmir", country: "India" },
  { city: "Iskandar Puteri", state: "Johor", country: "Malaysia" },
  { city: "Gujrat", state: "Punjab", country: "Pakistan" },
  { city: "Kota Bharu", state: "Kelantan", country: "Malaysia" },
  { city: "Albuquerque", state: "New Mexico", country: "United States" },
  { city: "Bokaro", state: "Jharkhand", country: "India" },
  { city: "Sukkur", state: "Sindh", country: "Pakistan" },
  { city: "Milwaukee", state: "Wisconsin", country: "United States" },
  { city: "Ile-Ife", state: "Osun State", country: "Nigeria" },
  { city: "Nanded", state: "Maharashtra", country: "India" },
  { city: "Kozhikode", state: "Kerala", country: "India" },
  { city: "Kolhapur", state: "Maharashtra", country: "India" },
  { city: "Kuantan", state: "Pahang", country: "Malaysia" },
  { city: "Owerri", state: "Imo State", country: "Nigeria" },
  { city: "Sungai Petani", state: "Kedah", country: "Malaysia" },
  { city: "Tucson", state: "Arizona", country: "United States" },
  { city: "Ajmer", state: "Rajasthan", country: "India" },
  { city: "Fresno", state: "California", country: "United States" },
  { city: "Calabar", state: "Cross River State", country: "Nigeria" },
  { city: "Sahiwal", state: "Punjab", country: "Pakistan" },
  { city: "Pasir Gudang", state: "Johor", country: "Malaysia" },
  { city: "Okara", state: "Punjab", country: "Pakistan" },
  { city: "Sacramento", state: "California", country: "United States" },
  { city: "Dehradun", state: "Uttarakhand", country: "India" },
  { city: "Erode", state: "Tamil Nadu", country: "India" },
  { city: "Durgapur", state: "West Bengal", country: "India" },
  { city: "Rahim Yar Khan", state: "Punjab", country: "Pakistan" },
  { city: "Siliguri", state: "West Bengal", country: "India" },
  { city: "Ujjain", state: "Madhya Pradesh", country: "India" },
  { city: "Bilimora", state: "Gujarat", country: "India" },
  { city: "Kasur", state: "Punjab", country: "Pakistan" },
  { city: "Atlanta", state: "Georgia", country: "United States" },
  { city: "Najran", state: "Najran Province", country: "Saudi Arabia" },
  { city: "Asansol", state: "West Bengal", country: "India" },
  { city: "Kota Kinabalu", state: "Sabah", country: "Malaysia" },
  { city: "Jalalpur Pirwala", state: "Punjab", country: "Pakistan" },
  { city: "Mangaluru", state: "Karnataka", country: "India" },
  { city: "Dera Ghazi Khan", state: "Punjab", country: "Pakistan" },
  { city: "Pindi Bhattian", state: "Punjab", country: "Pakistan" },
  { city: "Belagavi", state: "Karnataka", country: "India" },
  { city: "Miami", state: "Florida", country: "United States" },
  { city: "Omaha", state: "Nebraska", country: "United States" },
  { city: "Saharanpur", state: "Uttar Pradesh", country: "India" },
  { city: "Vellore", state: "Tamil Nadu", country: "India" },
  { city: "Raleigh", state: "North Carolina", country: "United States" },
  { city: "Malegaon", state: "Maharashtra", country: "India" },
  { city: "Modinagar", state: "Uttar Pradesh", country: "India" },
  { city: "Kansas City", state: "Missouri", country: "United States" },
  { city: "Long Beach", state: "California", country: "United States" },
  { city: "Gaya", state: "Bihar", country: "India" },
  { city: "Mesa", state: "Arizona", country: "United States" },
  { city: "Halifax", state: "Nova Scotia", country: "Canada" },
  { city: "Seeb", state: "Muscat", country: "Oman" },
  { city: "Staten Island", state: "New York", country: "United States" },
  { city: "Jalgaon", state: "Maharashtra", country: "India" },
  { city: "Kurnool", state: "Andhra Pradesh", country: "India" },
  { city: "Colorado Springs", state: "Colorado", country: "United States" },
  { city: "Virginia Beach", state: "Virginia", country: "United States" },
  { city: "Udaipur", state: "Rajasthan", country: "India" },
  { city: "Patiala", state: "Punjab", country: "India" },
  { city: "Sandakan", state: "Sabah", country: "Malaysia" },
  { city: "Laval", state: "Quebec", country: "Canada" },
  { city: "Uyo", state: "Akwa Ibom State", country: "Nigeria" },
  { city: "Akola", state: "Maharashtra", country: "India" },
  { city: "Kuala Terengganu", state: "Terengganu", country: "Malaysia" },
  { city: "Al Kharj", state: "Riyadh Region", country: "Saudi Arabia" },
  { city: "London", state: "Ontario", country: "Canada" },
  { city: "Tando Allahyar", state: "Sindh", country: "Pakistan" },
  { city: "Bogura", state: "Rajshahi Division", country: "Bangladesh" },
  { city: "Oakland", state: "California", country: "United States" },
  { city: "Korba", state: "Chhattisgarh", country: "India" },
  { city: "Alor Setar", state: "Kedah", country: "Malaysia" },
  { city: "Tampa", state: "Florida", country: "United States" },
  { city: "Tulsa", state: "Oklahoma", country: "United States" },
  { city: "Jhansi", state: "Uttar Pradesh", country: "India" },
  { city: "Minneapolis", state: "Minnesota", country: "United States" },
  { city: "Tuticorin", state: "Tamil Nadu", country: "India" },
  { city: "Ballari", state: "Karnataka", country: "India" },
  { city: "Kuching", state: "Sarawak", country: "Malaysia" },
  { city: "Bhagalpur", state: "Bihar", country: "India" },
  { city: "Agartala", state: "Tripura", country: "India" },
  { city: "Wichita", state: "Kansas", country: "United States" },
  { city: "Arlington", state: "Texas", country: "United States" },
  { city: "Khamis Mushait", state: "'Asir Region", country: "Saudi Arabia" },
  { city: "Chak Jhumra", state: "Punjab", country: "Pakistan" },
  { city: "Kakinada", state: "Andhra Pradesh", country: "India" },
  { city: "Latur", state: "Maharashtra", country: "India" },
  { city: "Dhule", state: "Maharashtra", country: "India" },
  { city: "Rohtak", state: "Haryana", country: "India" },
  { city: "Bakersfield", state: "California", country: "United States" },
  { city: "Seremban", state: "Negeri Sembilan", country: "Malaysia" },
  { city: "Tawau", state: "Sabah", country: "Malaysia" },
  { city: "Natore", state: "Rajshahi Division", country: "Bangladesh" },
  { city: "Kollam", state: "Kerala", country: "India" },
  { city: "Bilaspur", state: "Chhattisgarh", country: "India" },
  { city: "Cleveland", state: "Ohio", country: "United States" },
  { city: "Etobicoke", state: "Ontario", country: "Canada" },
  { city: "Larkana", state: "Sindh", country: "Pakistan" },
  { city: "Nawabshah", state: "Sindh", country: "Pakistan" },
  { city: "New Orleans", state: "Louisiana", country: "United States" },
  { city: "Burewala", state: "Punjab", country: "Pakistan" },
  { city: "Mingora", state: "Khyber Pakhtunkhwa", country: "Pakistan" },
  { city: "Bhilwara", state: "Rajasthan", country: "India" },
  { city: "Aurora", state: "Colorado", country: "United States" },
  { city: "Honolulu", state: "Hawaii", country: "United States" },
  { city: "Anaheim", state: "California", country: "United States" },
  { city: "Muzaffarnagar", state: "Uttar Pradesh", country: "India" },
  { city: "Coventry", state: "England", country: "United Kingdom" },
  { city: "Markham", state: "Ontario", country: "Canada" },
  { city: "Orlando", state: "Florida", country: "United States" },
  { city: "Mathura", state: "Uttar Pradesh", country: "India" },
  { city: "Nottingham", state: "England", country: "United Kingdom" },
  { city: "Vaughan", state: "Ontario", country: "Canada" },
  { city: "Shivamogga", state: "Karnataka", country: "India" },
  { city: "Alwar", state: "Rajasthan", country: "India" },
  { city: "Lexington", state: "Kentucky", country: "United States" },
  { city: "Junagadh", state: "Gujarat", country: "India" },
  { city: "Hafizabad", state: "Punjab", country: "Pakistan" },
  { city: "Chiniot", state: "Punjab", country: "Pakistan" },
  { city: "Reading", state: "England", country: "United Kingdom" },
  { city: "New Delhi", state: "Delhi", country: "India" },
  { city: "Riverside", state: "California", country: "United States" },
  { city: "Corpus Christi", state: "Texas", country: "United States" },
  { city: "Kingston upon Hull", state: "England", country: "United Kingdom" },
  { city: "Preston", state: "England", country: "United Kingdom" },
  { city: "Nizamabad", state: "Telangana", country: "India" },
  { city: "Cincinnati", state: "Ohio", country: "United States" },
  { city: "Santa Ana", state: "California", country: "United States" },
  { city: "Tumakuru", state: "Karnataka", country: "India" },
  { city: "Parbhani", state: "Maharashtra", country: "India" },
  { city: "Hisar", state: "Haryana", country: "India" },
  { city: "Firozabad", state: "Uttar Pradesh", country: "India" },
  { city: "Stockton", state: "California", country: "United States" },
  { city: "Pittsburgh", state: "Pennsylvania", country: "United States" },
  { city: "Saint Paul", state: "Minnesota", country: "United States" },
  { city: "Karnal", state: "Haryana", country: "India" },
  { city: "Bardhaman", state: "West Bengal", country: "India" },
  { city: "Miri", state: "Sarawak", country: "Malaysia" },
  { city: "Mardan", state: "Khyber Pakhtunkhwa", country: "Pakistan" },
  { city: "Swansea", state: "Wales", country: "United Kingdom" },
  { city: "Newcastle upon Tyne", state: "England", country: "United Kingdom" },
  { city: "Gatineau", state: "Quebec", country: "Canada" },
  { city: "Bihar Sharif", state: "Bihar", country: "India" },
  { city: "Rampur", state: "Uttar Pradesh", country: "India" },
  { city: "Darbhanga", state: "Bihar", country: "India" },
  { city: "Panipat", state: "Haryana", country: "India" },
];


/** Cities that get their own version of each prayer page: India's popular cities, the main cities abroad, then the top Muslim-populated cities (CR-036). */
export const PRAYER_PAGE_CITIES: SeoCity[] = (() => {
  const seen = new Set<string>();
  return [
    ...HOME_POPULAR_CITIES.map(city => ({ ...city, country: 'India' })),
    ...PRAYER_PAGE_CITIES_ABROAD,
    ...TOP_MUSLIM_POPULATION_CITIES,
  ].filter(city => {
    const key = citySlug(city.country ?? '') + '/' + citySlug(city.city);
    if (seen.has(key)) return false;
    seen.add(key);
    return true;
  });
})();

export function prayerPageBySlug(slug: string): PrayerPage | undefined {
  return PRAYER_PAGES.find(page => page.slug === slug);
}

export function prayerPageCity(country: string, city: string): SeoCity | undefined {
  return PRAYER_PAGE_CITIES.find(item => citySlug(item.country ?? '') === country && citySlug(item.city) === city);
}

export function prayerPageRoute(page: PrayerPage, city?: SeoCity | null): string {
  return city ? `/${page.slug}/${citySlug(city.country ?? '')}/${citySlug(city.city)}` : `/${page.slug}`;
}

/** "4:05 PM" from a Date whose local clock shows the city's time (as WaqtService returns them). */
export function clockTime(date: Date): string {
  const hours = date.getHours();
  const minutes = String(date.getMinutes()).padStart(2, '0');
  return `${hours % 12 || 12}:${minutes} ${hours < 12 ? 'AM' : 'PM'}`;
}

/** Today's prayer and makruh/nafl windows for a city, in the order a visitor reads them (item 2, CR-006 AC-1). */
const CITY_TODAY_ROWS: Array<{ key: string; name: string }> = [
  { key: 'fajr', name: 'Fajr' },
  { key: 'tulu', name: 'Sunrise' },
  { key: 'dhuhr', name: 'Dhuhr' },
  { key: 'asr', name: 'Asr' },
  { key: 'maghrib', name: 'Maghrib' },
  { key: 'isha', name: 'Isha' },
  { key: 'ishraq', name: 'Ishraq' },
  { key: 'chast', name: 'Chasht' },
  { key: 'zawal', name: 'Zawal' },
  { key: 'tahajjud', name: 'Tahajjud' }
];

/** Rows of the 'Prayer times today' table: each window's start and end, as the visitor sees them. */
export function cityTodayRows(times: Partial<Record<string, { start: Date; end: Date }>>): Array<{ name: string; start: string; end: string }> {
  return CITY_TODAY_ROWS
    .filter(row => times[row.key])
    .map(row => ({ name: row.name, start: clockTime(times[row.key]!.start), end: clockTime(times[row.key]!.end) }));
}

/** Links to every prayer page, in the given city's version when it has one. */
export function prayerPageLinks(city?: SeoCity | null): Array<{ name: string; link: string }> {
  const own = city ? prayerPageCity(citySlug(city.country ?? ''), citySlug(city.city)) : undefined;
  return PRAYER_PAGES.map(page => ({
    name: own ? `${page.name} time in ${own.city}` : `${page.name} time today`,
    link: prayerPageRoute(page, own)
  }));
}

export function prayerPageHeading(page: PrayerPage, city: SeoCity | null): string {
  return city ? `${page.name} Time Today in ${city.city}` : `${page.name} Time Today`;
}

/**
 * Lead text (e.g. today's times) followed by the page's description, within 160 characters (SEO-01).
 * Tries the full text, then the first sentence of the description, then truncates at a word.
 */
function fitDescription(lead: string, rest: string): string {
  const firstSentence = rest.split('. ')[0];
  const candidates = [lead + rest, lead + (firstSentence.endsWith('.') ? firstSentence : firstSentence + '.')];
  const fit = candidates.find(text => text.length <= 160);
  if (fit) return fit;
  const cut = (candidates[1]).slice(0, 157);
  return cut.slice(0, cut.lastIndexOf(' ')) + '...';
}

/** CR-036: prayer city title with today's time, within 60 characters; long city names use the shorter form. */
function cityPrayerTitle(pageName: string, city: string, start: string): string {
  const full = `${pageName} Time Today in ${city}: ${start} | SalahTime`;
  return full.length <= 60 ? full : `${pageName} Time in ${city}: ${start} | SalahTime`;
}

export function prayerPageMeta(
  page: PrayerPage,
  city: SeoCity | null,
  window?: PrayerWindowText | null,
  samples: Array<{ city: string; start: string }> = []
): PageMeta {
  const url = `${SITE_URL}${prayerPageRoute(page, city)}`;
  if (city) {
    const where = cityLocationContext(city);
    return {
      url,
      // Item 4: the city title carries today's time for the prayer (CR-006 AC-3).
      title: window
        ? cityPrayerTitle(page.name, city.city, window.start)
        : `${prayerPageHeading(page, city)} | SalahTime`,
      description: window
        ? fitDescription(`${page.name} time today in ${where}: ${window.start} to ${window.end}. `, page.summary)
        : fitDescription(`Check today's ${page.name} time in ${where}. `, page.summary)
    };
  }
  const sampleText = samples.length
    ? `Today's ${page.name} time: ${samples.map(sample => `${sample.city} ${sample.start}`).join(', ')}. `
    : '';
  return {
    url,
    title: page.genericTitle,
    description: page.genericDescription
      ? fitDescription(sampleText, page.genericDescription)
      : fitDescription(sampleText, `${page.summary} See ${page.name} time for your location.`)
  };
}

export function prayerPageIntro(page: PrayerPage, city: SeoCity | null): string {
  return city
    ? `Today's ${page.name} time in ${cityLocationContext(city)}, worked out from the city's location. ${page.summary}`
    : `Today's ${page.name} time for your location, with ${page.name} timings for cities across India. ${page.summary}`;
}

export function prayerPageFaq(page: PrayerPage, city: SeoCity | null): FaqItem[] {
  const items: FaqItem[] = [
    {
      question: `What time is ${page.name} today in ${city ? city.city : 'my location'}?`,
      answer: city
        ? `Today's ${page.name} time in ${cityLocationContext(city)} is shown at the top of this page, with the time it starts and ends.`
        : `Use your current location or pick a city on this page to see today's ${page.name} time where you are.`
    },
    {
      question: `What is ${page.name} also called?`,
      answer: `${page.name} is also written or searched as ${page.alsoCalled}.`
    },
    page.kind === 'makruh'
      ? {
        question: `Can I pray during ${page.name}?`,
        answer: 'No prayer should be offered during Zawal. Wait until it has passed; the time of Dhuhr starts straight after.'
      }
      : {
        question: `How many rakat are in ${page.name}?`,
        answer: page.summary
      },
    {
      question: `Which calculation method does SalahTime use for ${page.name}?`,
      answer: city && countryDefaults(city.country) && countryDefaults(city.country)?.method !== 'karachi'
        ? `For ${city.city}, ${cityMethodText(city)}, as most masjids in ${city.country} follow. You can change the method, madhab and minute offsets in Settings.`
        : 'By default the Karachi method (Fajr and Isha at 18°) and Hanafi Asr. You can change the method, madhab and minute offsets in Settings.'
    }
  ];
  return items;
}

export function prayerPageSchema(page: PrayerPage, city: SeoCity | null, meta: PageMeta): object {
  const crumbs = [
    { '@type': 'ListItem', position: 1, name: `${page.name} Time`, item: `${SITE_URL}${prayerPageRoute(page)}` },
    ...(city ? [{ '@type': 'ListItem', position: 2, name: city.city, item: meta.url }] : [])
  ];
  return {
    '@context': 'https://schema.org',
    '@graph': [
      {
        '@type': 'WebPage',
        name: meta.title,
        description: meta.description,
        url: meta.url,
        breadcrumb: { '@type': 'BreadcrumbList', itemListElement: crumbs }
      },
      faqPageSchema(prayerPageFaq(page, city))
    ]
  };
}

/** "Fajr 5:21 AM, Dhuhr 12:15 PM, …" for a city page's description. */
export function farzTimesText(times: Partial<Record<FarzKey, string>>): string {
  const names: Array<[FarzKey, string]> = [
    ['fajr', 'Fajr'], ['dhuhr', 'Dhuhr'], ['asr', 'Asr'], ['maghrib', 'Maghrib'], ['isha', 'Isha']
  ];
  return names.filter(([key]) => times[key]).map(([key, name]) => `${name} ${times[key]}`).join(', ');
}

// ---------------------------------------------------------------- dates (same text in the build and the app)

const MONTH_NAMES = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const WEEKDAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

/** "Tuesday 9 February 2027" (no locale differences between Node and browsers). */
export function longDate(date: Date): string {
  return `${WEEKDAY_NAMES[date.getDay()]} ${date.getDate()} ${MONTH_NAMES[date.getMonth()]} ${date.getFullYear()}`;
}

/** "Tue 9 Feb" */
export function shortDate(date: Date): string {
  return `${WEEKDAY_NAMES[date.getDay()].slice(0, 3)} ${date.getDate()} ${MONTH_NAMES[date.getMonth()].slice(0, 3)}`;
}

function addDays(date: Date, days: number): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
}

function dateKey(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function parseDateKey(key: string): Date {
  const [y, m, d] = key.split('-').map(Number);
  return new Date(y, m - 1, d);
}

// ---------------------------------------------------------------- Ramadan city pages (NF-009)

export const RAMADAN = { hijriYear: 1448, gregorianYear: 2027 };
export const RAMADAN_LIST_PATH = '/sehri-iftar';

export interface RamadanRange {
  start: Date;
  /** Days shown: the confirmed length, or 30 when the last one depends on the moon. */
  days: number;
  /** True when the last day is only kept if the Shawwal moon is not seen. */
  lastDayDepends: boolean;
  /** 'override' = back-office moon-sighting date; 'india-default' = Umm al-Qura + the country's local delay (CR-027). */
  source: 'override' | 'india-default' | 'umm-al-qura';
}

/**
 * Ramadan dates for a country. A back-office adjustment for that country wins; without one the country's
 * usual delay applies (CR-027: config/country-defaults.ts ramadanDelayDays — India, Pakistan, Bangladesh a day
 * after the Umm al-Qura calendar, as approved for India in NF-009); other countries follow Umm al-Qura.
 * delayDays not given: India only (the old rule), for callers that do not pass it.
 */
export function ramadanRange(
  ummAlQura: { start: Date; days: number },
  countrySlug: string,
  override?: { updatedStartDate: string; updatedEndDate: string } | null,
  delayDays?: number
): RamadanRange {
  if (override) {
    const start = parseDateKey(override.updatedStartDate);
    const end = parseDateKey(override.updatedEndDate);
    return { start, days: Math.round((end.getTime() - start.getTime()) / 86400000) + 1, lastDayDepends: false, source: 'override' };
  }
  const delay = delayDays ?? (countrySlug === 'india' ? 1 : 0);
  if (delay > 0) {
    return { start: addDays(ummAlQura.start, delay), days: 30, lastDayDepends: true, source: 'india-default' };
  }
  return { start: ummAlQura.start, days: ummAlQura.days, lastDayDepends: false, source: 'umm-al-qura' };
}

export interface RamadanDayTimes {
  sahri: Date;
  iftar: Date;
}

export interface RamadanDayRow {
  day: number;
  date: Date;
  dateText: string;
  sehri: string;
  iftar: string;
  depends: boolean;
}

/** One row per Ramadan day; timesFor is WaqtService with the default settings (build and app). */
export function ramadanDays(range: RamadanRange, timesFor: (date: Date) => RamadanDayTimes): RamadanDayRow[] {
  return Array.from({ length: range.days }, (_, index) => {
    const date = addDays(range.start, index);
    const times = timesFor(date);
    return {
      day: index + 1,
      date,
      dateText: shortDate(date),
      sehri: clockTime(times.sahri),
      iftar: clockTime(times.iftar),
      depends: range.lastDayDepends && index === range.days - 1
    };
  });
}

export function ramadanCityPath(city: SeoCity): string {
  return `${RAMADAN_LIST_PATH}/${citySlug(city.country ?? '')}/${citySlug(city.city)}`;
}

/** The Ramadan day for "today" (date-only compare), or null outside Ramadan. */
export function ramadanToday(rows: RamadanDayRow[], today: Date): RamadanDayRow | null {
  const key = dateKey(today);
  return rows.find(row => dateKey(row.date) === key) ?? null;
}

export function ramadanCityHeading(city: SeoCity): string {
  return `Sehri and Iftar Time in ${city.city} – Ramadan ${RAMADAN.gregorianYear}`;
}

export function ramadanCityMeta(city: SeoCity, rows: RamadanDayRow[], today: RamadanDayRow | null): PageMeta {
  const where = [city.city, city.state].filter(Boolean).join(', ');
  const first = rows[0];
  const startText = longDate(first.date);
  return {
    url: `${SITE_URL}${ramadanCityPath(city)}`,
    title: today
      ? firstFittingTitle([
        `${city.city} Sehri ${today.sehri}, Iftar ${today.iftar} Today – Ramadan ${RAMADAN.gregorianYear}`,
        `${city.city} Sehri ${today.sehri}, Iftar ${today.iftar} Today`
      ])
      : firstFittingTitle([
        `${city.city} Sehri & Iftar Time: Ramadan ${RAMADAN.gregorianYear} Timetable`,
        `${city.city} Sehri & Iftar Time – Ramadan ${RAMADAN.gregorianYear}`,
        `${city.city} Sehri Iftar – Ramadan ${RAMADAN.gregorianYear}`
      ]),
    description: clampDescription(today
      ? `Ramadan day ${today.day} in ${where}: Sehri ends ${today.sehri}, Iftar ${today.iftar}. Full Ramadan ${RAMADAN.gregorianYear} Sehri and Iftar timetable for ${city.city}.`
      : `Ramadan ${RAMADAN.gregorianYear} in ${where} is expected to begin on ${startText}. Day 1: Sehri ends ${first.sehri}, Iftar ${first.iftar}. Full ${rows.length}-day Sehri and Iftar timetable.`)
  };
}

export function ramadanCityIntro(city: SeoCity, rows: RamadanDayRow[], range: RamadanRange): string[] {
  const first = rows[0];
  const last = rows[range.lastDayDepends ? rows.length - 2 : rows.length - 1];
  const country = city.country || 'India';
  const delay = countryDefaults(country)?.ramadanDelayDays ?? 0;
  const sighting = range.source === 'override'
    ? `These dates follow the moon-sighting date announced for ${country}.`
    : delay > 0
      ? `The dates are expected and depend on the sighting of the moon; ${country} usually begins Ramadan one day after Saudi Arabia.`
      : `The dates follow the Umm al-Qura calendar and depend on the sighting of the moon; ${country} may announce a different date.`;
  return [
    `Ramadan ${RAMADAN.gregorianYear} (${RAMADAN.hijriYear} AH) in ${city.city} is expected to begin on ${longDate(first.date)}, with the first fast after Sehri that morning. ${sighting}`,
    `Sehri (Suhoor) ends at Fajr and Iftar is at Maghrib (sunset). The times below are worked out for ${city.city}'s coordinates with ${cityMethodText(city).replace(/ and .*$/, '')}; your local masjid may announce a few minutes' precaution.`,
    range.lastDayDepends
      ? `Ramadan has 29 or 30 days: the last fast is on ${longDate(last.date)} if the Shawwal moon is seen that evening, otherwise on ${longDate(rows[rows.length - 1].date)}.`
      : `The last fast is on ${longDate(last.date)}.`
  ];
}

export function ramadanCityFaq(city: SeoCity, rows: RamadanDayRow[]): FaqItem[] {
  const first = rows[0];
  // The odd nights 21, 23, 25, 27 and 29 begin at Maghrib on the evening of days 20, 22, 24, 26 and 28.
  const qadrNights = rows.filter(row => [20, 22, 24, 26, 28].includes(row.day)).map(row => shortDate(row.date));
  return [
    {
      question: `When does Ramadan ${RAMADAN.gregorianYear} start in ${city.city}?`,
      answer: `Ramadan ${RAMADAN.gregorianYear} is expected to start on ${longDate(first.date)} in ${city.city}, subject to the sighting of the moon the evening before.`
    },
    {
      question: `What is the Sehri and Iftar time in ${city.city} on the first day of Ramadan?`,
      answer: `On the first day of Ramadan ${RAMADAN.gregorianYear} in ${city.city}, Sehri ends at ${first.sehri} and Iftar is at ${first.iftar}.`
    },
    {
      question: 'How are Sehri and Iftar times calculated?',
      answer: `Sehri ends at the start of Fajr (dawn) and Iftar is at Maghrib (sunset), calculated for the city's latitude and longitude with ${cityMethodText(city).replace(/ and .*$/, '')}.`
    },
    {
      question: `When is Laylat al-Qadr in Ramadan ${RAMADAN.gregorianYear}?`,
      answer: `Laylat al-Qadr is sought in the odd nights of the last ten days. In ${city.city} these nights begin on the evenings of ${qadrNights.join(', ')}.`
    }
  ];
}

export function ramadanCitySchema(city: SeoCity, meta: PageMeta, faq: FaqItem[]): object {
  return {
    '@context': 'https://schema.org',
    '@graph': [
      {
        '@type': 'WebPage',
        name: meta.title,
        description: meta.description,
        url: meta.url,
        breadcrumb: {
          '@type': 'BreadcrumbList',
          itemListElement: [
            { '@type': 'ListItem', position: 1, name: 'Sehri and Iftar', item: `${SITE_URL}${RAMADAN_LIST_PATH}` },
            { '@type': 'ListItem', position: 2, name: city.city, item: meta.url }
          ]
        }
      },
      faqPageSchema(faq)
    ]
  };
}

// ---------------------------------------------------------------- monthly timetables (NF-010)

export interface CityMonth {
  year: number;
  /** 0-11 */
  month: number;
}

/** "november-2026" */
export function monthSlug(month: CityMonth): string {
  return `${MONTH_NAMES[month.month].toLowerCase()}-${month.year}`;
}

export function parseMonthSlug(slug: string): CityMonth | null {
  const match = /^([a-z]+)-(\d{4})$/.exec(slug ?? '');
  const index = match ? MONTH_NAMES.findIndex(name => name.toLowerCase() === match[1]) : -1;
  return match && index >= 0 ? { year: Number(match[2]), month: index } : null;
}

export function monthName(month: CityMonth): string {
  return `${MONTH_NAMES[month.month]} ${month.year}`;
}

/** The months that have a page: the current one and the next (MON-01). */
export function cityPageMonths(today: Date): CityMonth[] {
  const next = new Date(today.getFullYear(), today.getMonth() + 1, 1);
  return [
    { year: today.getFullYear(), month: today.getMonth() },
    { year: next.getFullYear(), month: next.getMonth() }
  ];
}

export function cityMonthPath(city: SeoCity, month: CityMonth): string {
  return `${cityRoute(city).join('/')}/${monthSlug(month)}`;
}

export interface CityMonthTimes {
  fajr: Date;
  tulu: Date;
  dhuhr: Date;
  asr: Date;
  maghrib: Date;
  isha: Date;
}

export interface CityMonthRow {
  day: number;
  dateText: string;
  friday: boolean;
  fajr: string;
  sunrise: string;
  dhuhr: string;
  asr: string;
  maghrib: string;
  isha: string;
}

export function cityMonthRows(month: CityMonth, timesFor: (date: Date) => CityMonthTimes): CityMonthRow[] {
  const days = new Date(month.year, month.month + 1, 0).getDate();
  return Array.from({ length: days }, (_, index) => {
    const date = new Date(month.year, month.month, index + 1);
    const t = timesFor(date);
    return {
      day: index + 1,
      dateText: shortDate(date),
      friday: date.getDay() === 5,
      fajr: clockTime(t.fajr),
      sunrise: clockTime(t.tulu),
      dhuhr: clockTime(t.dhuhr),
      asr: clockTime(t.asr),
      maghrib: clockTime(t.maghrib),
      isha: clockTime(t.isha)
    };
  });
}

export function cityMonthHeading(city: SeoCity, month: CityMonth): string {
  return `${city.city} Prayer Times ${monthName(month)}`;
}

export function cityMonthMeta(city: SeoCity, month: CityMonth, rows: CityMonthRow[]): PageMeta {
  const where = [city.city, city.state].filter(Boolean).join(', ');
  const first = rows[0];
  const last = rows[rows.length - 1];
  const name = monthName(month);
  return {
    url: `${SITE_URL}${cityMonthPath(city, month)}`,
    title: firstFittingTitle([
      `${city.city} Prayer Times ${name}: Namaz Timetable`,
      `${city.city} Prayer Times ${name}`,
      `${city.city} Namaz ${MONTH_NAMES[month.month].slice(0, 3)} ${month.year}`
    ]),
    description: clampDescription(
      `${name} namaz timetable for ${where}: Fajr ${first.fajr} on the 1st to ${last.fajr} on the ${last.day}${last.day === 31 ? 'st' : 'th'}, `
      + `Maghrib ${first.maghrib} to ${last.maghrib}. Daily Fajr, Sunrise, Dhuhr, Asr, Maghrib and Isha.`
    )
  };
}

export function cityMonthIntro(city: SeoCity, month: CityMonth): string {
  return `Daily prayer times in ${cityLocationContext(city)} for ${monthName(month)}: Fajr, Sunrise, Dhuhr, Asr, Maghrib `
    + `and Isha for every day of the month, calculated with ${cityMethodText(city)}. Fridays are marked for Jumu'ah.`;
}

export function cityMonthSchema(city: SeoCity, month: CityMonth, meta: PageMeta): object {
  return {
    '@context': 'https://schema.org',
    '@type': 'WebPage',
    name: meta.title,
    description: meta.description,
    url: meta.url,
    breadcrumb: {
      '@type': 'BreadcrumbList',
      itemListElement: [
        { '@type': 'ListItem', position: 1, name: 'Prayer Times', item: `${SITE_URL}/namaz-timings` },
        { '@type': 'ListItem', position: 2, name: city.city, item: `${SITE_URL}${cityRoute(city).join('/')}` },
        { '@type': 'ListItem', position: 3, name: monthName(month), item: meta.url }
      ]
    }
  };
}

// ---------------------------------------------------------------- city lists

export interface SeoLocation extends SeoCity {
  coordinates?: { latitude: number; longitude: number };
}

/**
 * City URLs that permanently redirect to another city page ("<country>/<city>" → "<country>/<city>").
 * - States listed in the location data as if they were cities go to the state capital. Kept as an
 *   explicit list: many real cities share their state's name (Puducherry, Dubai, Abu Dhabi,
 *   Istanbul), so the name alone can't tell them apart. Fix them in Back office → Locations too.
 * - Common names with no entry of their own (Delhi) go to the city people mean.
 */
// Only state names listed as cities and the Delhi duplicate redirect (2026-12-06). Every other entry was removed:
// the old and the new city URL are both valid pages, so they are not redirected.
// BEGIN indexed cities (2026-12-07 manual-action fix: generated from the Search Console Pages export, 3 months)
// Cities with at least one click. Other cities stay reachable but are noindex and out of the sitemaps.
export const INDEXED_CITY_KEYS: ReadonlySet<string> = new Set([
  'bahrain/manama',
  'bangladesh/bagerhat',
  'bangladesh/dhaka',
  'bangladesh/jessore',
  'bangladesh/mymensingh',
  'bangladesh/sylhet',
  'bangladesh/tangail',
  'canada/brampton',
  'canada/hamilton',
  'canada/kitchener',
  'canada/london',
  'canada/mississauga',
  'canada/new-westminster',
  'canada/oakville',
  'canada/toronto',
  'india/abohar',
  'india/adoni',
  'india/agartala',
  'india/agra',
  'india/ahmedabad',
  'india/ahmednagar',
  'india/aizawl',
  'india/ajmer',
  'india/akola',
  'india/aligarh',
  'india/alwar',
  'india/ambajogai',
  'india/ambala',
  'india/ambasamudram',
  'india/ambikapur',
  'india/ambur',
  'india/anand',
  'india/anantapur-ananthapuramu',
  'india/anantnag',
  'india/angul',
  'india/annamayya-rayachoti',
  'india/anpara',
  'india/aonla',
  'india/araria',
  'india/arrah',
  'india/asansol',
  'india/auraiya',
  'india/aurangabad',
  'india/azara',
  'india/badarpur',
  'india/badaun',
  'india/baheri',
  'india/baisi',
  'india/balaghat',
  'india/balasore',
  'india/ballari',
  'india/ballarpur',
  'india/ballia',
  'india/balotra',
  'india/balrampur',
  'india/banjari',
  'india/banka',
  'india/bapatla',
  'india/baramulla',
  'india/baran',
  'india/bareilly',
  'india/barpeta',
  'india/barshi',
  'india/basmat',
  'india/basoda',
  'india/basti',
  'india/bayana',
  'india/beed',
  'india/belagavi',
  'india/bengaluru',
  'india/berhampur',
  'india/betul',
  'india/bhadradri-kothagudem',
  'india/bhagalpur',
  'india/bharuch',
  'india/bhatkal',
  'india/bhavnagar',
  'india/bhawanipatna',
  'india/bhilai',
  'india/bhilwara',
  'india/bhiwadi',
  'india/bhiwandi',
  'india/bhiwani',
  'india/bhopal',
  'india/bhubaneswar',
  'india/bhusawal',
  'india/biaora',
  'india/bidar',
  'india/bihar-sharif',
  'india/bihta',
  'india/bijnor',
  'india/bilasipara',
  'india/bilaspur',
  'india/boisar',
  'india/bokaro',
  'india/bundi',
  'india/burhanpur',
  'india/buxar',
  'india/byasanagar',
  'india/chaibasa',
  'india/chakan',
  'india/chakdaha',
  'india/chandigarh',
  'india/charkhi-dadri',
  'india/chatra',
  'india/chauri-chaura',
  'india/chennai',
  'india/chidambaram',
  'india/chikhli',
  'india/chikkamagaluru',
  'india/chintamani',
  'india/chiplun',
  'india/chitrakoot-dham',
  'india/chittoor',
  'india/chittorgarh',
  'india/chomu',
  'india/choudwar',
  'india/coimbatore',
  'india/colonelganj',
  'india/contai',
  'india/coonoor',
  'india/cuttack',
  'india/damoh',
  'india/darbhanga',
  'india/datia',
  'india/daudnagar',
  'india/davanagere',
  'india/deesa',
  'india/dehradun',
  'india/deoband',
  'india/dewas',
  'india/dhampur',
  'india/dhamtari',
  'india/dhanbad',
  'india/dhar',
  'india/dharmanagar',
  'india/dharmapuri',
  'india/dharmavaram',
  'india/dharwad',
  'india/dhekiajuli',
  'india/dholka',
  'india/dhone',
  'india/dhule',
  'india/dhulian',
  'india/dibrugarh',
  'india/dindigul',
  'india/doddaballapura',
  'india/duliajan',
  'india/dumka',
  'india/durg',
  'india/durgapur',
  'india/dwarka',
  'india/eluru',
  'india/erode',
  'india/faizabad',
  'india/faridabad',
  'india/fatehpur',
  'india/firozabad',
  'india/gadag-betageri',
  'india/gandhidham',
  'india/gandhinagar',
  'india/gaya',
  'india/goalpara',
  'india/gobichettipalayam',
  'india/godavarikhani',
  'india/godda',
  'india/godhra',
  'india/gola-gokarannath',
  'india/gonda',
  'india/gopalganj',
  'india/gorakhpur',
  'india/goroimari',
  'india/greater-noida',
  'india/gudivada',
  'india/gudiyatham',
  'india/gumla',
  'india/guntakal',
  'india/guntur',
  'india/gurugram',
  'india/guwahati',
  'india/habra',
  'india/hailakandi',
  'india/haldia',
  'india/hamirpur',
  'india/hanumakonda',
  'india/hapur',
  'india/hardoi',
  'india/haridwar',
  'india/hassan',
  'india/hata',
  'india/haveri',
  'india/hazaribagh',
  'india/himatnagar',
  'india/hindaun',
  'india/hindupur',
  'india/hojai',
  'india/hoshiarpur',
  'india/howrah',
  'india/hubballi',
  'india/hubballi-dharwad',
  'india/hyderabad',
  'india/ichalkaranji',
  'india/idukki',
  'india/iltifatganj',
  'india/imphal',
  'india/indore',
  'india/islampur',
  'india/itanagar',
  'india/jabalpur',
  'india/jagatsinghpur',
  'india/jagtial',
  'india/jaipur',
  'india/jajpur',
  'india/jalalpur',
  'india/jalandhar',
  'india/jalgaon',
  'india/jalna',
  'india/jalpaiguri',
  'india/jammu',
  'india/jamnagar',
  'india/jamshedpur',
  'india/jamui',
  'india/jaunpur',
  'india/jayashankar-bhupalpally',
  'india/jhalawar',
  'india/jhanjharpur',
  'india/jhansi',
  'india/jharsuguda',
  'india/jind',
  'india/jogulamba-gadwal',
  'india/jorhat',
  'india/kadi',
  'india/kahalgaon',
  'india/kaimganj',
  'india/kakdwip',
  'india/kakinada',
  'india/kalaburagi',
  'india/kamareddy',
  'india/kamrej',
  'india/kandi',
  'india/kannur',
  'india/kanpur',
  'india/kanth',
  'india/kargil',
  'india/karwar',
  'india/kasganj',
  'india/katihar',
  'india/kattumannarkoil',
  'india/kavali',
  'india/khalilabad',
  'india/khambhat',
  'india/khammam',
  'india/khandwa',
  'india/kharagpur',
  'india/khargone',
  'india/khatauli',
  'india/kishanganj',
  'india/kochi',
  'india/kodarma',
  'india/kolhapur',
  'india/kolkata',
  'india/kondotty',
  'india/korba',
  'india/kothagudem',
  'india/kottayam',
  'india/kotwali',
  'india/kozhikode',
  'india/krishna-vijayawada',
  'india/kumbakonam',
  'india/kumuram-bheem-asifabad',
  'india/kunda',
  'india/kurnool',
  'india/kurukshetra',
  'india/kushinagar',
  'india/lakshadweep',
  'india/lohardaga',
  'india/lonavala',
  'india/lucknow',
  'india/ludhiana',
  'india/madanapalle',
  'india/madurai',
  'india/mahabubabad',
  'india/mahabubnagar',
  'india/mahagama',
  'india/mahesana',
  'india/malappuram',
  'india/malda',
  'india/malegaon',
  'india/malkapur',
  'india/manali',
  'india/mandsaur',
  'india/mangalagiri',
  'india/mangaluru',
  'india/mankachar',
  'india/mapusa',
  'india/masaurhi',
  'india/matabhanga',
  'india/mau',
  'india/mayiladuthurai',
  'india/medinipur',
  'india/meerut',
  'india/melvisharam',
  'india/mira-bhayandar',
  'india/modasa',
  'india/modinagar',
  'india/mohali',
  'india/moradabad',
  'india/morena',
  'india/motihari',
  'india/mumbai',
  'india/mumbra',
  'india/munger',
  'india/muzaffarnagar',
  'india/muzaffarpur',
  'india/mysuru',
  'india/nadiad',
  'india/nagaon',
  'india/nagarkurnool',
  'india/nagaur',
  'india/nagpur',
  'india/nainital',
  'india/nalanda',
  'india/nalgonda',
  'india/namakkal',
  'india/nanded',
  'india/nandurbar',
  'india/narasapuram',
  'india/narkatiaganj',
  'india/nashik',
  'india/neemuch',
  'india/new-delhi',
  'india/nirmal',
  'india/nizamabad',
  'india/north-lakhimpur',
  'india/ntr-vijayawada',
  'india/ongole',
  'india/orai',
  'india/ottapalam',
  'india/padmanabhapuram',
  'india/palakkad',
  'india/palanpur',
  'india/palnadu-guntur',
  'india/palvancha',
  'india/palwal',
  'india/pandharpur',
  'india/pandua',
  'india/panipat',
  'india/panvel',
  'india/paradip',
  'india/patna',
  'india/pattambi',
  'india/pipariya',
  'india/ponnani',
  'india/port-blair',
  'india/pratapgarh',
  'india/prayagraj',
  'india/proddatur',
  'india/puducherry',
  'india/pudukkottai',
  'india/pune',
  'india/purnea',
  'india/purnia',
  'india/pusad',
  'india/puttur',
  'india/raebareli',
  'india/raichur',
  'india/raipur',
  'india/rajgangpur',
  'india/rajkot',
  'india/ramanathapuram',
  'india/ramgarh',
  'india/rampur',
  'india/ranaghat',
  'india/ranchi',
  'india/ranga-reddy',
  'india/ranibennur',
  'india/ranipet',
  'india/rasra',
  'india/ratlam',
  'india/ratnagiri',
  'india/rayachoti',
  'india/rayagada',
  'india/rewa',
  'india/rishikesh',
  'india/roorkee',
  'india/rudrapur',
  'india/sagar',
  'india/sahar',
  'india/sahaswan',
  'india/sahibganj',
  'india/saktipur',
  'india/salem',
  'india/sambalpur',
  'india/sambhal',
  'india/sangamner',
  'india/sarai-mir',
  'india/satara',
  'india/satna',
  'india/sehore',
  'india/senapati',
  'india/sendhwa',
  'india/seohara',
  'india/serampore',
  'india/shahabad',
  'india/shahada',
  'india/shahapur',
  'india/shahdol',
  'india/shahjahanpur',
  'india/shegaon',
  'india/sheikhpura',
  'india/shikohabad',
  'india/shillong',
  'india/shimla',
  'india/shivamogga',
  'india/shorapur',
  'india/siddipet',
  'india/sikar',
  'india/silchar',
  'india/silvassa',
  'india/sitamarhi',
  'india/sitapur',
  'india/siuri',
  'india/siwan',
  'india/sonipat',
  'india/sri-ganganagar',
  'india/sri-potti-sriramulu-nellore',
  'india/sri-sathya-sai-puttaparthi',
  'india/srinagar',
  'india/sultanpur',
  'india/supaul',
  'india/surat',
  'india/suryapet',
  'india/taliparamba',
  'india/tanda',
  'india/tariani-chowk',
  'india/tezpur',
  'india/thalassery',
  'india/thane',
  'india/thanjavur',
  'india/thiruvananthapuram',
  'india/thrissur',
  'india/tikamgarh',
  'india/tindivanam',
  'india/tiruchirappalli',
  'india/tirunelveli',
  'india/tirupati',
  'india/tirupattur',
  'india/tirupur',
  'india/tirur',
  'india/tonk',
  'india/tral',
  'india/udgir',
  'india/udhampur',
  'india/udupi',
  'india/ujjain',
  'india/vadodara',
  'india/vaniyambadi',
  'india/vapi',
  'india/varanasi',
  'india/vasai-virar',
  'india/vellore',
  'india/veraval',
  'india/vijayawada',
  'india/vikarabad',
  'india/virudhachalam',
  'india/visakhapatnam',
  'india/vyara',
  'india/wani',
  'india/warangal',
  'india/washim',
  'india/west-godavari-bhimavaram',
  'india/yadgir',
  'india/yamunanagar',
  'india/ysr-kadapa',
  'indonesia/bojonegoro',
  'indonesia/jember',
  'kuwait/kuwait-city',
  'malaysia/ipoh',
  'malaysia/johor-bahru',
  'malaysia/kuala-lumpur',
  'oman/salalah',
  'pakistan/abbottabad',
  'pakistan/ahmedpur-east',
  'pakistan/alipur',
  'pakistan/alipur-chatha',
  'pakistan/bahawalpur',
  'pakistan/basirpur',
  'pakistan/bhakkar',
  'pakistan/bhera',
  'pakistan/burewala',
  'pakistan/chak-jhumra',
  'pakistan/charsadda',
  'pakistan/daska-kalan',
  'pakistan/dera-ghazi-khan',
  'pakistan/digri',
  'pakistan/duki',
  'pakistan/faisalabad',
  'pakistan/ghazi',
  'pakistan/gujar-khan',
  'pakistan/gujranwala',
  'pakistan/haripur',
  'pakistan/hasilpur',
  'pakistan/hayat-nam-kili',
  'pakistan/hyderabad',
  'pakistan/islamabad',
  'pakistan/islamabad-colony',
  'pakistan/jamshoro',
  'pakistan/kahuta',
  'pakistan/karachi',
  'pakistan/katlang',
  'pakistan/kot-addu',
  'pakistan/kundian',
  'pakistan/lahore',
  'pakistan/lal-qilla',
  'pakistan/layyah',
  'pakistan/liaquatpur',
  'pakistan/manga',
  'pakistan/mansehra',
  'pakistan/mian-channu',
  'pakistan/mianwali',
  'pakistan/multan',
  'pakistan/muzaffarabad',
  'pakistan/nankana-sahib',
  'pakistan/nowshera',
  'pakistan/pasrur',
  'pakistan/peshawar',
  'pakistan/pindi-bhattian',
  'pakistan/rabwah',
  'pakistan/ratodero',
  'pakistan/rawalpindi',
  'pakistan/renala-khurd',
  'pakistan/safdarabad',
  'pakistan/sahiwal',
  'pakistan/sanghar',
  'pakistan/sarai-alamgir',
  'pakistan/sialkot',
  'pakistan/sibi',
  'pakistan/skardu',
  'pakistan/talagang',
  'saudi-arabia/buraidah',
  'saudi-arabia/makkah',
  'saudi-arabia/riyadh',
  'saudi-arabia/taif',
  'singapore/singapore',
  'united-arab-emirates/dubai',
  'united-arab-emirates/jebel-ali',
  'united-kingdom/bolton',
  'united-kingdom/cardiff',
  'united-kingdom/dewsbury',
  'united-kingdom/glasgow',
  'united-kingdom/huddersfield',
  'united-kingdom/leicester',
  'united-kingdom/london',
  'united-kingdom/manchester',
  'united-kingdom/newcastle-upon-tyne',
  'united-kingdom/northampton',
  'united-kingdom/nottingham',
  'united-kingdom/portsmouth',
  'united-kingdom/rochdale',
  'united-kingdom/southampton',
  'united-kingdom/southend-on-sea',
  'united-kingdom/swindon',
  'united-states/baltimore',
  'united-states/bensalem-township',
  'united-states/boston',
  'united-states/bridgeport',
  'united-states/buffalo',
  'united-states/chicago',
  'united-states/clarksville',
  'united-states/corona',
  'united-states/cutler-bay',
  'united-states/dearborn',
  'united-states/el-paso',
  'united-states/fort-lauderdale',
  'united-states/gaithersburg',
  'united-states/huntington-station',
  'united-states/huntsville',
  'united-states/indio',
  'united-states/louisville',
  'united-states/manteca',
  'united-states/memphis',
  'united-states/miami',
  'united-states/new-york-city',
  'united-states/orlando',
  'united-states/oxnard',
  'united-states/pittsburgh',
  'united-states/plano',
  'united-states/river-oaks',
  'united-states/round-lake-beach',
  'united-states/saint-louis',
  'united-states/santa-barbara',
  'united-states/schaumburg',
  'united-states/seattle',
  'united-states/sunnyvale',
  'united-states/syracuse',
  'united-states/tampa',
  'united-states/tinley-park',
  'united-states/toledo',
  'united-states/tracy',
  'united-states/west-palm-beach',
]);
// END indexed cities
export const CITY_URL_REDIRECTS: Record<string, string> = {
  'india/arunachal-pradesh': 'india/itanagar',
  'india/manipur': 'india/imphal',
  'india/delhi': 'india/new-delhi',
  'india/mahbubnagar': 'india/mahabubnagar',
  'united-states/brooklyn': 'united-states/new-york-city',
  'united-states/queens': 'united-states/new-york-city',
  'united-states/the-bronx': 'united-states/new-york-city',
  'canada/north-york': 'canada/toronto',
  'canada/scarborough': 'canada/toronto'
};

export function isIndexedCity(city: SeoCity | null): boolean {
  if (!city) {
    return true;
  }
  return INDEXED_CITY_KEYS.has(`${citySlug(city.country ?? '')}/${citySlug(city.city)}`);
}

/** A location whose URL redirects elsewhere (see CITY_URL_REDIRECTS): it gets no page or link. */
export function isStateNameEntry(location: SeoLocation, _all?: SeoLocation[]): boolean {
  return `${citySlug(location.country ?? '')}/${citySlug(location.city)}` in CITY_URL_REDIRECTS;
}

function distanceKm(a: SeoLocation, b: SeoLocation): number {
  if (!a.coordinates || !b.coordinates) {
    return Number.POSITIVE_INFINITY;
  }
  const rad = (deg: number) => deg * Math.PI / 180;
  const dLat = rad(b.coordinates.latitude - a.coordinates.latitude);
  const dLon = rad(b.coordinates.longitude - a.coordinates.longitude);
  const h = Math.sin(dLat / 2) ** 2
    + Math.cos(rad(a.coordinates.latitude)) * Math.cos(rad(b.coordinates.latitude)) * Math.sin(dLon / 2) ** 2;
  return 12742 * Math.asin(Math.sqrt(h));
}

/** The closest other cities in the same country, nearest first (for "Prayer times in cities near X"). */
export function nearbyCities<T extends SeoLocation>(city: SeoLocation, all: T[], limit = 12): T[] {
  const slug = citySlug(city.city);
  const seen = new Set<string>([slug]);
  return all
    .filter(other => other.country === city.country && !isStateNameEntry(other, all))
    .map(other => ({ other, km: distanceKm(city, other) }))
    .filter(entry => Number.isFinite(entry.km))
    .sort((a, b) => a.km - b.km)
    .filter(entry => {
      const key = citySlug(entry.other.city);
      if (seen.has(key)) {
        return false;
      }
      seen.add(key);
      return true;
    })
    .slice(0, limit)
    .map(entry => entry.other);
}

export function nearbyCitiesHeading(city: SeoCity): string {
  return `Prayer times in cities near ${city.city}`;
}

// ---------------------------------------------------------------- duas

export interface SeoDua {
  id: number;
  title: string;
  arabic?: string;
  transliteration?: string;
  translation?: string;
  reference?: string;
}

export interface SeoDuaCategory {
  slug: string;
  title: string;
  description?: string;
  duas: SeoDua[];
}

export const DUA_LIST_PATH = '/duas';

/**
 * duas.json categories with their duas resolved: only the "all" category holds the full duas, the
 * others list dua ids into it (same rule as DuaDataService.normalizeCategories).
 */
export function duaCategoriesFromData(data: { categories: any[] }): SeoDuaCategory[] {
  const all = data.categories.find(category => category.slug === 'all');
  const byId = new Map<number, SeoDua>((all?.duas ?? [])
    .filter((entry: unknown) => typeof entry === 'object')
    .map((entry: SeoDua) => [entry.id, entry]));
  return data.categories.map(category => ({
    ...category,
    duas: (category.duas ?? [])
      .map((entry: unknown) => typeof entry === 'number' ? byId.get(entry) : entry as SeoDua)
      .filter((entry: SeoDua | undefined): entry is SeoDua => !!entry)
  }));
}

export function duaCategoryPath(category: SeoDuaCategory): string {
  return `${DUA_LIST_PATH}/${category.slug}`;
}

function clampTitle(main: string, suffix = ' | SalahTime', max = 62): string {
  const room = max - suffix.length;
  if (main.length <= room) {
    return `${main}${suffix}`;
  }
  const cut = main.slice(0, room);
  // Prefer ending at a list item ("…: Before eating, After eating"), never on "and" or a comma.
  const atComma = cut.lastIndexOf(',');
  const shortened = (atComma > room / 2 ? cut.slice(0, atComma) : cut.slice(0, cut.lastIndexOf(' ')))
    .replace(/(\s+(and|or|with|&amp;|&))+$/i, '')
    .replace(/[\s,:;–-]+$/, '');
  return `${shortened}${suffix}`;
}

/** The first title that fits without shortening; otherwise the last one, shortened. */
function firstFittingTitle(options: string[], suffix = ' | SalahTime', max = 62): string {
  const fits = options.find(option => option.length + suffix.length <= max);
  return fits ? `${fits}${suffix}` : clampTitle(options[options.length - 1], suffix, max);
}

function clampDescription(text: string, max = 158): string {
  if (text.length <= max) {
    return text;
  }
  const cut = text.slice(0, max - 1);
  return `${cut.slice(0, cut.lastIndexOf(' '))}…`;
}

/** Duas page for one category, e.g. /duas/eating: every dua in it, with Arabic and meaning. */
export function duaCategoryMeta(category: SeoDuaCategory): PageMeta & { heading: string } {
  const heading = `${category.title} Duas`;
  const names = category.duas.map(dua => dua.title);
  const count = category.duas.length;
  const description = clampDescription(
    `${heading}: ${count} masnoon ${count === 1 ? 'dua' : 'duas'} with Arabic text, transliteration, `
    + `English meaning and hadith reference: ${names.join(', ')}.`
  );
  return {
    heading,
    title: clampTitle(`${heading}: ${names.slice(0, 3).join(', ')}`),
    description,
    url: `${SITE_URL}${duaCategoryPath(category)}`
  };
}

export function duaCategorySchema(category: SeoDuaCategory): object {
  const meta = duaCategoryMeta(category);
  return {
    '@context': 'https://schema.org',
    '@type': 'WebPage',
    name: meta.title,
    description: meta.description,
    url: meta.url,
    breadcrumb: {
      '@type': 'BreadcrumbList',
      itemListElement: [
        { '@type': 'ListItem', position: 1, name: 'Duas', item: `${SITE_URL}${DUA_LIST_PATH}` },
        { '@type': 'ListItem', position: 2, name: meta.heading, item: meta.url }
      ]
    }
  };
}
