<?php

return [
    /*
     * DSN de Sentry. Si está vacío (ej. desarrollo local o pruebas),
     * Sentry permanece inactivo sin afectar el rendimiento ni los logs.
     */
    'dsn' => env('SENTRY_DSN'),

    /*
     * Entorno reportado a Sentry (production, staging, local).
     */
    'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production')),

    /*
     * Tasa de muestreo para trazas de rendimiento (0.0 desactiva tracing
     * para mantener bajo el consumo en el plan gratuito).
     */
    'traces_sample_rate' => env('SENTRY_TRACES_SAMPLE_RATE') === null
        ? 0.0
        : (float) env('SENTRY_TRACES_SAMPLE_RATE'),

    /*
     * No enviar PII genérico automáticamente (solo contexto mínimo de usuario).
     */
    'send_default_pii' => false,
];
