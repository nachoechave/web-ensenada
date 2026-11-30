import { afterNextRender, Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';

import { Footer } from '../../components/footer/footer';
import { Navbar } from '../../components/navbar/navbar';
import { NoticiasDestacadas } from '../../components/noticias-destacadas/noticias-destacadas';
import { PortalIcon } from '../../components/portal-icon/portal-icon';
import { cloneDefaultPortalContent } from '../../config/site-content';
import { PortalContentService } from '../../services/portal-content.service';
import { mediaUrl, MediaUrl } from '../../core/media-url.pipe';

@Component({
  selector: 'app-home',
  imports: [MediaUrl, RouterLink, Navbar, NoticiasDestacadas, Footer, PortalIcon],
  templateUrl: './home.html',
  styleUrls: ['./home.css', './home-telefonos.css', './home-hero-overrides.css', './home-intendencia-overrides.css', './home-hibrido.css'],
})
export class Home {
  private readonly portalContentService = inject(PortalContentService);
  private readonly destroyRef = inject(DestroyRef);
  private carouselTimer?: ReturnType<typeof setInterval>;

  readonly contenido = signal(cloneDefaultPortalContent());
  readonly heroIndex = signal(0);

  constructor() {
    this.destroyRef.onDestroy(() => this.detenerCarousel());
    afterNextRender(() => this.iniciarCarousel());

    this.portalContentService
      .obtenerPublico(true)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((contenido) => {
        this.contenido.set(contenido);
        this.heroIndex.set(0);
        this.precargarHero();
        this.iniciarCarousel();
      });
  }

  iconoTelefono(icono: string): string {
    const iconos: Record<string, string> = {
      salud: '✚', policia: '★', bomberos: '♨', proteccion: '♡', telefono: '☎',
    };
    return iconos[icono] ?? '☎';
  }

  enlaceTelefono(numero: string): string | null {
    const limpio = (numero ?? '').replace(/[\s().-]/g, '');
    return /^\+?\d{2,15}$/.test(limpio) ? 'tel:' + limpio : null;
  }

  esInterno(url: string): boolean {
    return url.startsWith('/') && !url.startsWith('//');
  }

  iconoSecretaria(id: string): string {
    const iconos: Record<string, string> = {
      'hacienda-produccion': 'building',
      'desarrollo-social': 'users',
      'salud-medio-ambiente': 'heart',
      'obras-publicas': 'hardhat',
      'servicios-publicos': 'building',
      'inspeccion-control-urbano': 'document',
      'seguridad-justicia': 'document',
      'gestion-publica': 'building',
      'secretaria-privada': 'building',
      gobierno: 'building',
    };
    return iconos[id] ?? 'building';
  }

  seleccionarHero(index: number): void {
    if (index < 0 || index >= this.contenido().hero.imagenes.length) return;
    this.heroIndex.set(index);
  }

  private iniciarCarousel(): void {
    this.detenerCarousel();
    if (this.contenido().hero.imagenes.length < 2) return;
    if (typeof window === 'undefined') return;
    // El CSS elimina las transiciones con movimiento reducido, sin detener la rotación.

    const intervalo = Math.max(3, this.contenido().hero.intervaloSegundos) * 1000;
    this.carouselTimer = setInterval(() => {
      this.heroIndex.update((actual) => (actual + 1) % this.contenido().hero.imagenes.length);
    }, intervalo);
  }

  private detenerCarousel(): void {
    if (!this.carouselTimer) return;
    clearInterval(this.carouselTimer);
    this.carouselTimer = undefined;
  }

  private precargarHero(): void {
    if (typeof Image === 'undefined') return;
    for (const url of this.contenido().hero.imagenes) {
      const image = new Image();
      image.src = mediaUrl(url);
    }
  }
}
