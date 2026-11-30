import { Pipe, PipeTransform } from '@angular/core';
import { environment } from '../../environments/environment';

const historicalOrigins = new Set([
  'https://www.ensenada.gov.ar', 'https://ensenada.gov.ar',
  'https://prueba.ensenada.gov.ar', 'https://api.ensenada.gov.ar',
]);

/** Resolve for display only: never rewrite the CMS/news model sent back to the API. */
export function mediaUrl(value: string | null | undefined): string {
  if (!value || !environment.production) return value ?? '';
  try {
    const url = new URL(value, 'https://www.ensenada.gov.ar');
    if (url.username || url.password || !historicalOrigins.has(url.origin)
        || !/^\/uploads\/(noticias|sitio|hacienda|proveedores)\/[^/]+$/.test(url.pathname)
        || /[%\\]/.test(url.pathname)) return value;
    return `https://api.ensenada.gov.ar${url.pathname}${url.search}${url.hash}`;
  } catch { return value; }
}

@Pipe({ name: 'mediaUrl', standalone: true })
export class MediaUrl implements PipeTransform {
  transform(value: string | null | undefined): string { return mediaUrl(value); }
}
