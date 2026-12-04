import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

const DOCS = {
    en: { title: 'LiveUX FileManager for Pure PHP 8.3+', intro: 'Framework-agnostic PHP File Manager & DAM with zero external dependencies for local disk storage, optional League Flysystem (S3, R2, GCS, SFTP), and PSR-7/14/16 bridges.', start: 'Quick Start', flysystem: 'Cloud Storage (Optional Flysystem)', psr: 'Framework Integration (PSR-7)' },
    tr: { title: 'Saf PHP 8.3+ için LiveUX FileManager', intro: 'Yerel disk için sıfır harici bağımlılıklı, framework-bağımsız PHP Dosya Yöneticisi ve DAM. S3/R2/GCS/SFTP için opsiyonel League Flysystem ve PSR-7/14/16 köprüleri içerir.', start: 'Hızlı Başlangıç', flysystem: 'Bulut Depolama (Opsiyonel Flysystem)', psr: 'Framework Entegrasyonu (PSR-7)' },
    fr: { title: 'LiveUX FileManager pour PHP 8.3+ Pur', intro: 'Gestionnaire de fichiers PHP indépendant de tout framework, sans dépendance externe pour le disque local, avec passerelles optionnelles League Flysystem et PSR-7/14/16.', start: 'Démarrage rapide', flysystem: 'Stockage Cloud (Flysystem optionnel)', psr: 'Intégration Framework (PSR-7)' },
    de: { title: 'LiveUX FileManager für Reines PHP 8.3+', intro: 'Framework-unabhängiger PHP File Manager & DAM ohne externe Abhängigkeiten für lokalen Speicher, mit optionaler League Flysystem- und PSR-7/14/16-Unterstützung.', start: 'Schnellstart', flysystem: 'Cloud-Speicher (Optional Flysystem)', psr: 'Framework-Integration (PSR-7)' },
    es: { title: 'LiveUX FileManager para PHP 8.3+ Puro', intro: 'Gestor de archivos PHP independiente de frameworks, sin dependencias externas para disco local, con puentes opcionales League Flysystem y PSR-7/14/16.', start: 'Inicio rápido', flysystem: 'Almacenamiento en la nube (Flysystem opcional)', psr: 'Integración con Frameworks (PSR-7)' },
    ar: { title: 'LiveUX FileManager لـ PHP 8.3+ الخالص', intro: 'مدير ملفات PHP مستقل تماماً عن أطر العمل بدون أي تبعيات خارجية للتخزين المحلي، مع دعم اختياري لـ League Flysystem و PSR-7/14/16.', start: 'البدء السريع', flysystem: 'التخزين السحابي (Flysystem اختياري)', psr: 'التكامل مع أطر العمل (PSR-7)' },
    it: { title: 'LiveUX FileManager per PHP 8.3+ Puro', intro: 'File Manager PHP indipendente da framework senza dipendenze esterne per disco locale, con supporto opzionale League Flysystem e PSR-7/14/16.', start: 'Avvio rapido', flysystem: 'Cloud Storage (Flysystem opzionale)', psr: 'Integrazione Framework (PSR-7)' },
    pt: { title: 'LiveUX FileManager para PHP 8.3+ Puro', intro: 'Gerenciador de arquivos PHP independente de framework sem dependências externas para disco local, com pontes opcionais League Flysystem e PSR-7/14/16.', start: 'Início rápido', flysystem: 'Armazenamento em Nuvem (Flysystem opcional)', psr: 'Integração com Frameworks (PSR-7)' },
    nl: { title: 'LiveUX FileManager voor Puur PHP 8.3+', intro: 'Framework-onafhankelijke PHP File Manager & DAM zonder externe afhankelijkheden voor lokale opslag, met optionele League Flysystem- en PSR-7/14/16-bruggen.', start: 'Snel aan de slag', flysystem: 'Cloudopslag (Optioneel Flysystem)', psr: 'Framework-integratie (PSR-7)' },
    pl: { title: 'LiveUX FileManager dla Czystego PHP 8.3+', intro: 'Niezależny od frameworków menedżer plików PHP bez zewnętrznych zależności dla dysku lokalnego, z opcjonalnym wsparciem League Flysystem oraz PSR-7/14/16.', start: 'Szybki start', flysystem: 'Chmura (Opcjonalny Flysystem)', psr: 'Integracja z frameworkami (PSR-7)' },
    ja: { title: 'Pure PHP 8.3+ 向け LiveUX FileManager', intro: 'フレームワーク非依存・ローカルディスク外部依存ゼロの PHP ファイルマネージャー＆DAM。オプションで League Flysystem（S3/R2/GCS）と PSR-7/14/16 に対応。', start: 'クイックスタート', flysystem: 'クラウドストレージ（任意 Flysystem）', psr: 'フレームワーク連携（PSR-7）' },
    zh_CN: { title: '纯 PHP 8.3+ LiveUX FileManager', intro: '不依赖任何框架的纯 PHP 文件管理器与 DAM：本地存储零外部依赖，可选 League Flysystem（S3/R2/GCS/SFTP）与 PSR-7/14/16 桥接。', start: '快速开始', flysystem: '云存储（可选 Flysystem）', psr: '框架集成（PSR-7）' },
};

for (const [locale, d] of Object.entries(DOCS)) {
    const dir = path.join(ROOT, 'docs', locale);
    fs.mkdirSync(dir, { recursive: true });
    fs.writeFileSync(
        path.join(dir, 'README.md'),
        `# ${d.title}\n\n${d.intro}\n\n## ${d.start}\n\n\`\`\`php\nrequire_once __DIR__ . '/autoload.php';\n\n$fm = LiveUX\\FileManager\\FileManager::create(new LiveUX\\FileManager\\Config\\FileManagerConfig(\n    volumes: [new LiveUX\\FileManager\\Config\\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],\n));\n\necho $fm->renderHtml(['theme' => 'tailwind', 'locale' => '${locale}']);\n\`\`\`\n\n## ${d.flysystem}\n\n\`\`\`php\nnew VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));\n\`\`\`\n\n## ${d.psr}\n\n\`\`\`php\n$bridge = new LiveUX\\FileManager\\Http\\Psr7Bridge($fm);\n$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);\n\`\`\`\n`,
        'utf8',
    );
}
console.log(`Generated file-manager-php docs for ${Object.keys(DOCS).length} locales.`);
