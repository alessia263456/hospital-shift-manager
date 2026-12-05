# Contracts — proiect2

<!-- graffino-agentic:begin v1 -->
> Promises across a boundary. **Provided:** this repo owns the contract; the text
> lives here only. **Consumed:** a link to the provider's entry plus the fields this
> repo relies on. **External:** what we rely on from a third-party service.
> Changing a provided contract is a PROPOSAL (AGENTS.md → The gate) and the plan
> lists the consumers' files too. Status: `approved` · `proposed` · `superseded-by`.
<!-- graffino-agentic:end -->

## Index
- C-001 · Hospital Shift Manager REST API · provided

## Provided

### C-001 · Hospital Shift Manager REST API
- **Status:** approved
- **Confirmed:** 2026-12-05
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in the planned `frontend/` directory.
- **Shape:** [REST API documentation](../API.md) records endpoint access, payloads, status codes and validation errors. Initial route examples are proposed.
- **Rules:** Maintain handwritten TypeScript types and verify response structures with PHPUnit. Use no OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Error status:** Scheduling conflicts at submission or final approval return HTTP 409. Invalid request fields return HTTP 422.
- **Business rules:** Enforce the [confirmed department rules](BUSINESS-RULES.md).
- **Evidence:** Project owner's API documentation and testing instructions, recorded in `docs/API.md`. Implementation pending.
- **Source:** user · confidence high
