"""Concilia identidades, planes y versiones de marcas. Solo lee los lotes y genera evidencias locales."""

import argparse
from collections import Counter, defaultdict
from csv import DictReader, DictWriter
from hashlib import sha256
import json
from pathlib import Path
import re
from struct import unpack_from
from unicodedata import normalize
from urllib.parse import urlsplit
from zlib import crc32


def require(condition, detail):
    if not condition:
        raise ValueError(detail)


def digest(path):
    return sha256(path.read_bytes()).hexdigest()


def read_json(path):
    return json.loads(path.read_text(encoding='utf-8-sig'))


def read_csv(path):
    with path.open(encoding='utf-8-sig', newline='') as stream:
        return list(DictReader(stream))


def keyed(rows, field, count, label):
    result = {row[field]: row for row in rows}
    require(len(rows) == len(result) == count, f'{label}: número de filas o duplicados')
    return result


def label_key(name):
    # La comparación de alias conserva las diferencias de producto, aunque quite espacios, acentos y puntuación.
    return ''.join(char for char in normalize('NFKD', name.casefold()) if char.isalnum())


def file_in(root, relative):
    path = (root / relative).resolve(strict=True)
    require(path.is_relative_to(root) and path.is_file(), f'Ruta fuera del lote: {relative}')
    return path


def https(url):
    parts = urlsplit(url)
    return parts.scheme == 'https' and bool(parts.hostname) and not (parts.username or parts.password)


def verify_manifest(root):
    text = (root / 'MANIFEST.sha256').read_text(encoding='utf-8-sig')
    rows = [line.split('  ', 1) for line in text.splitlines()]
    by_name = {name: expected for expected, name in rows}
    actual = {file.relative_to(root).as_posix() for file in root.rglob('*') if file.is_file()}
    require(len(rows) == len(by_name) == 160 and actual == set(by_name) | {'MANIFEST.sha256'},
            'El lote nuevo difiere del inventario de archivos del anexo')
    for name, expected in by_name.items():
        require(digest(file_in(root, name)) == expected, f'Huella del lote nuevo discrepante: {name}')
    return by_name


def check_png(path, expected_hash, dimensions):
    # CRC y límites detectan daños estructurales. La huella conserva los bytes exactos del original.
    data = path.read_bytes()
    require(33 <= len(data) <= 262144 and data.startswith(b'\x89PNG\r\n\x1a\n')
            and sha256(data).hexdigest() == expected_hash, f'PNG o SHA discrepante: {path.name}')
    require(data[12:16] == b'IHDR' and unpack_from('>I', data, 8)[0] == 13
            and list(unpack_from('>II', data, 16)) == dimensions
            and all(0 < size <= 192 for size in dimensions), f'Dimensiones discrepantes: {path.name}')
    offset = 8
    found = set()
    while offset + 12 <= len(data):
        length, kind = unpack_from('>I4s', data, offset)
        next_offset = offset + length + 12
        require(next_offset <= len(data), f'Chunk truncado: {path.name}')
        received_crc = unpack_from('>I', data, next_offset - 4)[0]
        require(crc32(data[offset + 4:next_offset - 4]) == received_crc, f'CRC discrepante: {path.name}')
        found.add(kind)
        offset = next_offset
        if kind == b'IEND':
            require(length == 0 and offset == len(data), f'Terminación PNG inválida: {path.name}')
            break
    require({b'IHDR', b'IDAT', b'IEND'} <= found, f'PNG incompleto: {path.name}')


def brand(row, original_credit, classic):
    if classic:
        source = row['logo_source']
        require(original_credit['servicio'] == row['name']
                and original_credit['origen'] == source['source_url']
                and original_credit['proveedor'] == source['provider']
                and original_credit['tipo'] == source['asset_kind']
                and original_credit['licencia / estado'] == source['license_status']
                and original_credit['sha256 archivo'] == row['logo_sha256'], f'Crédito discrepante: {row["slug"]}')
        evidence = 'CC BY-SA 4.0 documentada con crédito' if row['slug'] in {'filmin', 'pcloud'} else 'permiso específico no acreditado en ADR-043'
        return {'provider': source['provider'], 'source_url': source['source_url'],
                'declared_author': original_credit['autor declarado'] or None,
                'declared_terms': source['license_status'], 'terms_url': original_credit['condiciones / licencia URL'] or None,
                'review': 'decisión histórica conservada', 'historical_reference': 'ADR-043 / FIX-0017',
                'evidence': evidence, 'source_metadata': source, 'credit_record': original_credit}

    source = row['icon']
    require(original_credit['categoria_slug'] == row['category_slug']
            and original_credit['nombre'] == row['name'] and original_credit['origen_icono'] == source['provider']
            and original_credit['url_origen'] == source['source_url'] and original_credit['logo'] == row['logo']
            and original_credit['sha256_png'] == row['logo_sha256']
            and original_credit['estado_marca'] == row['logo_review_status'] == 'pending_brand_review',
            f'Procedencia discrepante: {row["slug"]}')
    evidence = {'official': 'el origen es un icono del proveedor', 'simple_icons': 'la colección conserva sus avisos',
                'mirror': 'el origen documentado es una réplica de favicon'}
    origin_type = source['provider'] if source['provider'] == 'simple_icons' else (
        'official' if source['provider'].startswith('official_') else 'mirror')
    return {'provider': source['provider'], 'source_url': source['source_url'], 'declared_author': None,
            'declared_terms': source.get('upstream_license'), 'terms_url': source.get('upstream_guidelines'),
            'review': row['logo_review_status'], 'evidence': evidence[origin_type], 'source_metadata': source,
            'required_evidence': 'condición aplicable a la variante gráfica exacta y al destino pretendido'}


def reconcile(prior, new, design, matrix, distributed, review):
    categories = keyed(distributed['categories'], 'slug', 9, 'Categorías Laravel')
    original_rows = keyed(read_json(prior / 'services-150.json'), 'slug', 150, 'Lote original')
    fresh_rows = keyed(read_json(new / 'inventario-servicios.json'), 'slug', 150, 'Lote nuevo')
    original_credits = keyed(read_csv(prior / 'fuentes-150.csv'), 'slug', 150, 'Procedencias originales')
    fresh_credits = keyed(read_csv(new / 'inventario-servicios.csv'), 'slug', 150, 'Procedencias nuevas')
    laravel = keyed(distributed['services'], 'slug', 150, 'Catálogo Laravel')
    source_base = keyed(read_json(new / 'inventario-base.json')['entries'], 'slug', 150, 'Referencia del lote nuevo')
    index = keyed(read_csv(matrix), 'Slug', 300, 'Matriz de Nova')
    design_text = (design / 'assets/catalog.js').read_text(encoding='utf-8-sig')
    design_data = json.JSONDecoder().raw_decode(design_text.split('window.NOVA_SERVICES=', 1)[1])[0]
    design_rows = keyed(design_data, 'slug', 300, 'Datos de diseño')
    terms_path = Path(__file__).with_name('catalogo-planes-0038.csv')
    terms = keyed(read_csv(terms_path), 'slug', 39, 'Cotejo comercial')
    checksums = verify_manifest(new)
    require(not (original_rows.keys() & fresh_rows.keys()) and original_rows.keys() == laravel.keys() == source_base.keys()
            and original_rows.keys() == original_credits.keys() and fresh_rows.keys() == fresh_credits.keys(),
            'Cobertura o colisión de slugs entre lotes')
    expected = original_rows.keys() | fresh_rows.keys()
    require(index.keys() == expected == design_rows.keys(), 'El diseño y la matriz no describen las mismas filas')
    require({row['slug'] for row in fresh_rows.values() if row['pricing_confirmation'] == 'revisar_pagina_oficial'}
            == terms.keys() - {'appbox'}, 'Cobertura del cotejo comercial de 38 casos')

    rows = []
    for slug in sorted(expected):
        classic = slug in original_rows
        row = original_rows[slug] if classic else fresh_rows[slug]
        credit = original_credits[slug] if classic else fresh_credits[slug]
        require(re.fullmatch(r'[a-z0-9]+(?:-[a-z0-9]+)*', slug) and len(slug) <= 80 and 0 < len(row['name']) <= 160,
                f'Slug o nombre no representable: {slug}')
        category = row['category_slug']
        record = brand(row, credit, classic)
        mark = row['logo_sha256']
        require(category in categories and https(row['website']) and https(record['source_url']), f'Categoría u origen no válido: {slug}')
        if classic:
            require(all(laravel[slug][key] == row[key] == source_base[slug][key] for key in ('name', 'category_slug')),
                    f'Definición existente discrepante: {slug}')
            pricing = {'prior_status': 'catalogo_existente', 'prior_url': None}
        else:
            require(https(row['pricing_url']) and credit['planes'] == row['pricing_url']
                    and credit['estado_planes'] == row['pricing_confirmation'], f'Plan discrepante: {slug}')
            pricing = {'prior_status': row['pricing_confirmation'], 'prior_url': row['pricing_url'], 'prior_check': row['pricing']}
        price_review = terms.get(slug)
        if price_review:
            require(price_review['alcance'] in {'proveedor', 'canal'} and https(price_review['fuente']) and price_review['observacion'],
                    f'Recibo comercial no válido: {slug}')
            pricing['review'] = {key: price_review[key] for key in ('alcance', 'fuente', 'observacion')} | {'checked_on_utc': review}

        label = 'Actual' if classic else 'Nuevo'
        require(index[slug] == {'Slug': slug, 'Servicio': row['name'], 'Categoría': category, 'Lote': label,
                    'Sitio': row['website'], 'Procedencia del logo': record['source_url'], 'SHA-256 PNG': mark,
                    'Planes': 'catálogo instalado' if classic else row['pricing_confirmation']},
                f'Discrepancia de la matriz consolidada: {slug}')
        require(design_rows[slug] == {'slug': slug, 'name': row['name'], 'category': category, 'website': row['website'],
                    'img': f'assets/logos/{slug}.png', 'source': record['source_url']}, f'Discrepancia en datos del diseño: {slug}')
        require(row['logo'] == f'logos/{category}/{slug}.png', f'Ruta de logo discrepante: {slug}')
        if not classic:
            require(checksums[row['logo']] == mark, f'PNG nuevo discrepante del manifiesto: {slug}')
        check_png(file_in(prior if classic else new, row['logo']), mark, row['logo_dimensions'])
        require(digest(file_in(design, design_rows[slug]['img'])) == mark, f'PNG de diseño discrepante: {slug}')
        record.update({'sha256': mark, 'path': row['logo'], 'dimensions': row['logo_dimensions'], 'design_path': design_rows[slug]['img']})
        # La denominación comercial contrastada se aplica tras cotejar los nombres de los originales.
        # El nombre previo se conserva como alias del mismo slug y la versión de marca mantiene su identidad.
        name = row['name']
        aliases = row.get('aliases', [])
        if price_review and (current_name := price_review['nombre_vigente']):
            require(price_review['alcance'] == 'proveedor' and current_name == current_name.strip()
                    and len(current_name) <= 160 and bool(label_key(current_name)), f'Nombre vigente no válido: {slug}')
            if current_name != name:
                aliases = list(dict.fromkeys([*aliases, name]))
                name = current_name
        rows.append({'slug': slug, 'name': name, 'category_slug': category, 'lot': label, 'website': row['website'],
            'aliases': aliases, 'pricing': pricing, 'mark': record})

    by_text = defaultdict(set)
    by_host = defaultdict(list)
    for row in rows:
        for label in [row['slug'], row['name'], *row['aliases']]:
            by_text[label_key(label)].add(row['slug'])
        by_host[urlsplit(row['website']).hostname.removeprefix('www.')].append(row['slug'])
    require(all(len(ids) == 1 for ids in by_text.values()), 'Colisión de nombre o alias al normalizar')
    require(len({label_key(row['name']) for row in rows}) == len({row['mark']['sha256'] for row in rows}) == 300,
            'Nombres o SHA-256 de marca duplicados')
    shared = {host: sorted(slugs) for host, slugs in by_host.items() if len(slugs) > 1}
    require(shared == {'microsoft.com': ['microsoft-365', 'onedrive']}, 'Dominio compartido pendiente de revisión')
    require({row['category_slug'] for row in rows} == categories.keys(), 'Categorías sin representación')
    return rows, categories, shared


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('installed-lot', 'new-lot', 'design', 'matrix', 'distributed', 'output'):
        parser.add_argument('--' + name, type=Path, required=True)
    parser.add_argument('--review-date', default='2026-12-28', choices=['2026-12-28'], help='Fecha UTC del cotejo comercial de esta edición')
    args = parser.parse_args()
    original, new, design = [item.resolve(strict=True) for item in (args.installed_lot, args.new_lot, args.design)]
    installed = read_json(args.distributed)
    rows, categories, shared = reconcile(original, new, design, args.matrix, installed, args.review_date)
    output = args.output.resolve()
    require(not any(output.is_relative_to(root) for root in (original, new, design)), 'El destino invade un lote fuente')
    output.mkdir(exist_ok=True, parents=True)
    cases = [row for row in rows if row['pricing']['prior_status'] == 'revisar_pagina_oficial']
    classifications = Counter(row['pricing']['review']['alcance'] for row in cases)
    subset = [{key: row[key] for key in ('slug', 'name', 'website')} | {'fuente_inicial': row['pricing']['prior_url'],
        'resultado_inicial': row['pricing']['prior_check']['status']} | row['pricing']['review'] for row in cases]
    bundle = {'categories': categories, 'services': rows}
    (output / 'catalogo-conciliado.json').write_bytes((json.dumps(bundle, ensure_ascii=False, indent=2) + '\n').encode())
    with (output / 'planes-revisados-38.csv').open('w', encoding='utf-8', newline='') as stream:
        writer = DictWriter(stream, fieldnames=list(subset[0]), lineterminator='\n')
        writer.writeheader()
        writer.writerows(subset)
    summary = {'services': len(rows), 'categories': len(categories), 'png_sha_distinct': 300, 'design_png_sha_equal': 300,
               'lot': Counter(row['lot'] for row in rows), 'shared_domains': shared, 'commercial_cases': classifications,
               'upstream_brand_rights': Counter(row['mark']['review'] for row in rows),
               'new_manifest_sha256': digest(new / 'MANIFEST.sha256'), 'matrix_sha256': digest(args.matrix)}
    (output / 'resumen.json').write_bytes((json.dumps(summary, ensure_ascii=False, indent=2) + '\n').encode())
    print(f'{len(rows)} servicios, {len(categories)} categorías, 300 PNG con huella cotejada y {len(cases)} fichas de planes revisadas.')


if __name__ == '__main__':
    main()
