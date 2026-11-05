import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { copyFileSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import process from 'node:process';
import test from 'node:test';

function renderCompose() {
    const directory = mkdtempSync(join(tmpdir(), 'instagram-compose-test-'));

    try {
        copyFileSync(
            new URL('../compose.yaml', import.meta.url),
            join(directory, 'compose.yaml'),
        );
        writeFileSync(
            join(directory, '.env'),
            [
                'N8N_ENCRYPTION_KEY=isolated-compose-test-key',
                'POS_BASE_URL=http://tepinta-operational',
                'POS_DOCKER_NETWORK=tepinta-production',
                'META_GRAPH_API_VERSION=v26.0',
                'META_INSTAGRAM_USER_ID=isolated-test-account',
            ].join('\n'),
        );

        return JSON.parse(
            execFileSync(
                'docker',
                [
                    'compose',
                    '--project-name',
                    'instagram-compose-test',
                    '--file',
                    join(directory, 'compose.yaml'),
                    '--env-file',
                    join(directory, '.env'),
                    'config',
                    '--format',
                    'json',
                ],
                {
                    encoding: 'utf8',
                    env: { PATH: process.env.PATH, HOME: directory },
                },
            ),
        );
    } finally {
        rmSync(directory, { recursive: true, force: true });
    }
}

const configuration = renderCompose();
const service = configuration.services.n8n;

test('n8n resolves public media through the verified public DNS server', () => {
    assert.deepEqual(service.dns, ['1.1.1.1']);
});

test('n8n retains its image, private port, credentials volume and POS network', () => {
    assert.deepEqual(Object.keys(configuration.services), ['n8n']);
    assert.equal(service.image, 'docker.n8n.io/n8nio/n8n:2.32.7');
    assert.equal(service.ports[0].host_ip, '127.0.0.1');
    assert.equal(service.ports[0].published, '5678');
    assert.equal(service.ports[0].target, 5678);
    assert.equal(service.volumes[0].type, 'volume');
    assert.equal(service.volumes[0].source, 'n8n-data');
    assert.equal(service.volumes[0].target, '/home/node/.n8n');
    assert.equal(
        configuration.volumes['n8n-data'].name,
        'instagram-compose-test_n8n-data',
    );
    assert.equal(
        service.environment.N8N_ENCRYPTION_KEY,
        'isolated-compose-test-key',
    );
    assert.equal(
        service.environment.POS_BASE_URL,
        'http://tepinta-operational',
    );
    assert.deepEqual(Object.keys(service.networks).sort(), ['default', 'pos']);
    assert.equal(configuration.networks.pos.name, 'tepinta-production');
});
