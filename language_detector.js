import { loadModule } from 'cld3-asm';

let identifier;

export async function initDetector() {
    const factory = await loadModule();
    identifier = factory.create(0, 1000);
}

export function detectLanguage(text, supportedLanguages) {
    if (!identifier) {
        throw new Error('El detector de idioma no ha sido inicializado.');
    }

    const cleanText = text.replace(/[^\p{L}\p{M}]+/gu, ' ').trim();

    if ((cleanText.match(/\p{L}/gu)?.length ?? 0) < 10) {
        return null;
    }

    const result = identifier.findLanguage(cleanText);

    if (result.is_reliable && result.probability >= 0.75 && supportedLanguages.includes(result.language)) {
        return result.language;
    }

    return null;
}
