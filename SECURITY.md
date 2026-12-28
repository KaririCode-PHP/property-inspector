# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

Report vulnerabilities privately to [security@kariricode.org](mailto:security@kariricode.org), not in a public issue. Include the affected version, a description and, if possible, a reproduction.

**Supported versions:** the latest 4.x release.

Security-relevant behaviour:

- **Reflection.** The inspector reads non-public properties by design and never writes. The applier writes only a new instance. Build change keys from your own property names, never from request field names.
- **Copies.** Unsupported object shapes (internal state or actual dynamic state) are rejected with 2523. The copy's constructor does not run, so validate the copy before trusting it. Copies are shallow with respect to referenced objects; handlers and hooks must not mutate shared state.
- **Exceptions.**
  - The package's own failures belong to `Configuration`, with stable codes.
    The Runtime compatibility family remains until 5.0.0 (ADR-014).
  - Messages never contain the cause's message or a rejected value (E-047).
  - Exceptions from your handler or your property hooks propagate unchanged.

Threat model and ASVS 5.0 requirement map: [docs/security/THREAT-MODEL.md](docs/security/THREAT-MODEL.md). Measured checks: [quality record](docs/quality/QD-V4103-COMPLIANCE.md); the records of earlier releases stay in [docs/quality](docs/quality).
