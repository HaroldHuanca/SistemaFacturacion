#!/usr/bin/env bash
set -euo pipefail

if (( $# == 0 )); then
    printf 'Uso: bash tools/lectores/configurar-puertos.sh PUERTO_USB [PUERTO_USB ...]\n' >&2
    exit 2
fi

regla=$(mktemp)
trap 'rm -f "$regla"' EXIT
for puerto in "$@"; do
    if [[ ! "$puerto" =~ ^[a-zA-Z0-9_.:+-]+-usb-[a-zA-Z0-9_.:+-]+$ || "$puerto" =~ :[0-9]+\.[0-9]+$ ]]; then
        printf 'Usa el valor puerto_usb del listado, sin número de interfaz.\n' >&2
        exit 2
    fi
    printf 'SUBSYSTEM=="input", KERNEL=="event*", ENV{ID_BUS}=="usb", ENV{ID_INPUT_KEYBOARD}=="1", ENV{ID_PATH}=="%s:*", TAG+="uaccess"\n' "$puerto" >> "$regla"
done

destino=/etc/udev/rules.d/71-tienda-puertos-usb.rules
if [[ -n "${DISPLAY:-}${WAYLAND_DISPLAY:-}" ]] && command -v pkexec >/dev/null; then
    pkexec /usr/bin/install -o root -g root -m 0644 "$regla" "$destino"
    pkexec /usr/bin/udevadm control --reload-rules
else
    sudo install -o root -g root -m 0644 "$regla" "$destino"
    sudo udevadm control --reload-rules
fi

printf 'Configura LECTORES_PUERTOS_USB con estos valores y reconecta los lectores.\n'
(IFS=,; printf 'LECTORES_PUERTOS_USB=%s\n' "$*")
