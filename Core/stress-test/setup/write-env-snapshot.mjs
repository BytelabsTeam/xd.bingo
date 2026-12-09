import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { buildConfig, envSnapshot } from './lib/config.mjs';

const reportDir = process.env.REPORT_DIR;
if (!reportDir) {
    throw new Error('REPORT_DIR is not set');
}

mkdirSync(reportDir, { recursive: true });
writeFileSync(
    join(reportDir, 'env-snapshot.json'),
    JSON.stringify(envSnapshot(buildConfig()), null, 2),
);
