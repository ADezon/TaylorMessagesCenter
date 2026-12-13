import express from 'express';

import { detectLanguage, initDetector } from './language_detector.js';

const host = '127.0.0.1';
const port = Number(process.env.LANGUAGE_DETECTOR_PORT ?? 3101);

if (!Number.isInteger(port) || port < 1 || port > 65535) {
    throw new Error('LANGUAGE_DETECTOR_PORT debe ser un puerto válido.');
}

await initDetector();

const app = express();

app.use(express.json({ limit: '16kb' }));

app.get('/health', (_request, response) => {
    response.json({ status: 'ok' });
});

app.post('/detect', (request, response) => {
    const { text, languages } = request.body ?? {};

    if (typeof text !== 'string' || !Array.isArray(languages)
        || languages.length === 0 || !languages.every((language) => typeof language === 'string' && /^[a-z]{2}$/.test(language))) {
        return response.status(400).json({ error: 'Se requieren text y languages válidos.' });
    }

    return response.json({ language: detectLanguage(text, languages) });
});

app.listen(port, host, (error) => {
    if (error) {
        throw error;
    }

    console.log('Detector de idioma escuchando en http://' + host + ':' + port);
});
