import { mediaUrl } from './media-url.pipe';
import { environment } from '../../environments/environment';

describe('Resolución de medios sin modificar datos', () => {
  const old = environment.production;
  beforeEach(() => { environment.production = true; });
  afterEach(() => { environment.production = old; });
  it('resuelve módulos e históricos, conserva query y deja assets/enlaces externos', () => {
    for (const module of ['noticias','sitio','hacienda','proveedores']) {
      const path = `/uploads/${module}/historica.webp`;
      expect(mediaUrl(path)).toBe(`https://api.ensenada.gov.ar${path}`);
      expect(mediaUrl(`https://prueba.ensenada.gov.ar${path}`)).toBe(`https://api.ensenada.gov.ar${path}`);
    }
    expect(mediaUrl('/uploads/hacienda/historico.pdf?descargar=true')).toBe('https://api.ensenada.gov.ar/uploads/hacienda/historico.pdf?descargar=true');
    for (const value of ['/assets/logo.png','https://externo.test/foto.jpg','/noticias/slug']) expect(mediaUrl(value)).toBe(value);
  });
  it('no confunde hosts parecidos ni filtra credenciales', () => {
    for (const value of ['https://www.ensenada.gov.ar.evil.test/uploads/noticias/a.webp','https://u:p@www.ensenada.gov.ar/uploads/noticias/a.webp']) expect(mediaUrl(value)).toBe(value);
    const content={ imagen: '/uploads/noticias/foto.webp' }; mediaUrl(content.imagen);
    expect(content.imagen).toBe('/uploads/noticias/foto.webp');
  });
});
