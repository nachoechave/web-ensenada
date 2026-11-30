import { MediaUrl } from '../../core/media-url.pipe';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';

import { Footer } from '../../components/footer/footer';
import { Navbar } from '../../components/navbar/navbar';
import { cloneDefaultPortalContent } from '../../config/site-content';
import { PortalContentService } from '../../services/portal-content.service';

@Component({
  selector: 'app-intendencia',
  imports: [MediaUrl, Navbar, Footer],
  templateUrl: './intendencia.html',
  styleUrl: './intendencia.css',
})
export class Intendencia {
  private readonly portalContentService = inject(PortalContentService);
  private readonly destroyRef = inject(DestroyRef);

  readonly contenido = signal(cloneDefaultPortalContent());

  constructor() {
    this.portalContentService
      .obtenerPublico(true)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((contenido) => this.contenido.set(contenido));
  }
}
