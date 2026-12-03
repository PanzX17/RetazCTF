// Test-only secrets, the counterpart of apps/web/.env.testing. Production code has no defaults,
// so every test run supplies its own values here. Never reuse these outside tests.
process.env.ORCHESTRATOR_API_SECRET ??= "test-orchestrator-api-secret-0123456789abcdef";
process.env.LAB_PROXY_HMAC_SECRET ??= "test-lab-proxy-hmac-secret-0123456789abcdef";
process.env.FLAG_HMAC_SECRET ??= "test-flag-hmac-secret-0123456789abcdef";
process.env.TELEMETRY_HMAC_SECRET ??= "test-telemetry-hmac-secret-0123456789abcdef";
