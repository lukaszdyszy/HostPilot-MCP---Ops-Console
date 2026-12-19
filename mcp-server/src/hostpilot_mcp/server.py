"""Rejestracja narzędzi MCP i uruchomienie transportu."""

from mcp.server import MCPServer

from hostpilot_mcp import __version__

mcp: MCPServer = MCPServer(
    name="hostpilot",
    title="HostPilot Ops",
    version=__version__,
    instructions=(
        "Narzędzia do podglądu i obsługi usług hostingowych. Akcje zmieniające stan "
        "mogą wymagać zatwierdzenia przez człowieka (pending approval)."
    ),
)

# Narzędzia rejestrowane są tutaj (@mcp.tool()); każde waliduje wejście
# schematem z hostpilot_mcp.schemas i deleguje decyzję do backendu.


def main() -> None:
    mcp.run()


if __name__ == "__main__":
    main()
