#!/usr/bin/env bash
# ==============================================================================
# dsBilling - Auto Installer OpenVPN Server (Kompatibel RouterOS v6 & v7)
# ==============================================================================
# Mode TCP port 1194, topologi net30, autentikasi user/password + per-router CCD
# agar bekerja stabil di balik CGNAT/NAT untuk MikroTik ROS v6 maupun ROS v7.

set -euo pipefail

if [ "$EUID" -ne 0 ]; then
  echo "[-] Gagal: Jalankan sebagai root (sudo bash scripts/setup-openvpn.sh)"
  exit 1
fi

export DEBIAN_FRONTEND=noninteractive

echo "[1/5] Menginstal OpenVPN & Easy-RSA..."
apt-get update -qq
apt-get install -y -qq openvpn easy-rsa curl

OVPN_DIR="/etc/openvpn/server"
CCD_DIR="/etc/openvpn/ccd"
EASYRSA_DIR="/etc/openvpn/easy-rsa"

mkdir -p "$OVPN_DIR" "$CCD_DIR"

echo "[2/5] Menyiapkan Sertifikat CA & Server (OpenVPN)..."
if [ ! -f "$OVPN_DIR/server.crt" ] || [ ! -f "$OVPN_DIR/ca.crt" ] || [ ! -f "$OVPN_DIR/dh.pem" ]; then
  rm -rf "$EASYRSA_DIR"
  if command -v make-cadir >/dev/null 2>&1; then
    make-cadir "$EASYRSA_DIR"
  else
    cp -r /usr/share/easy-rsa "$EASYRSA_DIR"
  fi
  pushd "$EASYRSA_DIR" >/dev/null
  EASYRSA_BATCH=1 ./easyrsa init-pki
  EASYRSA_BATCH=1 EASYRSA_REQ_CN="dsBilling-VPN-CA" ./easyrsa build-ca nopass
  EASYRSA_BATCH=1 ./easyrsa build-server-full server nopass
  ./easyrsa gen-dh
  popd >/dev/null

  cp "$EASYRSA_DIR/pki/ca.crt" "$OVPN_DIR/ca.crt"
  cp "$EASYRSA_DIR/pki/issued/server.crt" "$OVPN_DIR/server.crt"
  cp "$EASYRSA_DIR/pki/private/server.key" "$OVPN_DIR/server.key"
  cp "$EASYRSA_DIR/pki/dh.pem" "$OVPN_DIR/dh.pem"
  chmod 600 "$OVPN_DIR/server.key"
fi

echo "[3/5] Menyiapkan Autentikasi User/Password & Helper dsb-vpn-add..."
USERS_FILE="$OVPN_DIR/users.txt"
if [ ! -f "$USERS_FILE" ]; then
  touch "$USERS_FILE"
fi
chmod 600 "$USERS_FILE"

cat <<'EOF' > "$OVPN_DIR/checkpsw.sh"
#!/usr/bin/env bash
set -euo pipefail
USERS_FILE="/etc/openvpn/server/users.txt"
[ -f "$USERS_FILE" ] || exit 1

if [ -n "${1:-}" ] && [ -f "$1" ]; then
  username=$(sed -n '1p' "$1" | tr -d '\r\n')
  password=$(sed -n '2p' "$1" | tr -d '\r\n')
fi

[ -n "${username:-}" ] && [ -n "${password:-}" ] || exit 1

while IFS=' ' read -r u p _; do
  [ -z "${u:-}" ] && continue
  case "$u" in \#*) continue ;; esac
  if [ "$u" = "$username" ] && [ "$p" = "$password" ]; then
    exit 0
  fi
done < "$USERS_FILE"

exit 1
EOF
chmod 700 "$OVPN_DIR/checkpsw.sh"

EXISTING_OLT_ROUTES=""
if [ -f "$OVPN_DIR/server.conf" ]; then
  EXISTING_OLT_ROUTES=$(sed -n '/^# BEGIN OLT ROUTES$/,/^# END OLT ROUTES$/{/^# BEGIN OLT ROUTES$/d;/^# END OLT ROUTES$/d;p}' "$OVPN_DIR/server.conf" || true)
fi

cat <<'EOF' > "$OVPN_DIR/server.conf"
port 1194
proto tcp
dev tun
topology net30

ca /etc/openvpn/server/ca.crt
cert /etc/openvpn/server/server.crt
key /etc/openvpn/server/server.key
dh /etc/openvpn/server/dh.pem

# VPS Tunnel IP: 10.200.0.1
server 10.200.0.0 255.255.255.0
ifconfig-pool-persist /etc/openvpn/server/ipp.txt
client-config-dir /etc/openvpn/ccd

# Autentikasi username/password per router (tanpa perlu client cert per router)
verify-client-cert none
username-as-common-name
script-security 2
auth-user-pass-verify /etc/openvpn/server/checkpsw.sh via-file

# Parameter kripto yang didukung bersama oleh MikroTik RouterOS v6 dan v7
data-ciphers AES-256-CBC:AES-128-CBC
data-ciphers-fallback AES-256-CBC
cipher AES-256-CBC
auth SHA1
tls-server
tls-version-min 1.2

keepalive 10 60
persist-key
persist-tun
status /var/log/openvpn-status.log
log-append /var/log/openvpn.log
verb 3
# BEGIN OLT ROUTES
# END OLT ROUTES
EOF

if [ -n "$EXISTING_OLT_ROUTES" ]; then
  while IFS= read -r route_line; do
    [ -z "$route_line" ] && continue
    sed -i "/^# END OLT ROUTES/i ${route_line}" "$OVPN_DIR/server.conf"
  done <<< "$EXISTING_OLT_ROUTES"
fi

cat <<'EOF' > /usr/local/bin/dsb-vpn-add
#!/usr/bin/env bash
set -euo pipefail

if [ "$EUID" -ne 0 ]; then
  echo "Jalankan sebagai root."
  exit 1
fi

if [ $# -lt 2 ]; then
  echo "Pemakaian: dsb-vpn-add <username> <password> [cidr_olt_opsional]"
  echo "Contoh   : dsb-vpn-add router-pusat Rahasia123! 192.168.50.0/24"
  exit 1
fi

USER_NAME="$1"
USER_PASS="$2"
OLT_CIDR="${3:-}"
USERS_FILE="/etc/openvpn/server/users.txt"
CCD_DIR="/etc/openvpn/ccd"
SERVER_CONF="/etc/openvpn/server/server.conf"

if ! [[ "$USER_NAME" =~ ^[a-zA-Z0-9._-]+$ ]]; then
  echo "[-] Username hanya boleh huruf, angka, titik, garis bawah, atau tanda hubung."
  exit 1
fi

if [[ "$USER_PASS" =~ [[:space:]] ]]; then
  echo "[-] Password VPN tidak boleh mengandung spasi."
  exit 1
fi

# Alokasi otomatis blok /30 berikutnya (mulai dari 10.200.0.6 / peer 10.200.0.5)
USED_IPS=""
if [ -d "$CCD_DIR" ]; then
  USED_IPS=$(grep -h "^ifconfig-push " "$CCD_DIR"/* 2>/dev/null | awk '{print $2}' || true)
fi

CLIENT_IP=""
PEER_IP=""
if [ -f "$CCD_DIR/$USER_NAME" ]; then
  CLIENT_IP=$(grep -m1 "^ifconfig-push " "$CCD_DIR/$USER_NAME" | awk '{print $2}' || true)
  PEER_IP=$(grep -m1 "^ifconfig-push " "$CCD_DIR/$USER_NAME" | awk '{print $3}' || true)
fi

if [ -z "$CLIENT_IP" ]; then
  OCTET=6
  while [ "$OCTET" -le 250 ]; do
    CAND="10.200.0.${OCTET}"
    if ! echo "$USED_IPS" | grep -qx "$CAND"; then
      CLIENT_IP="$CAND"
      PEER_IP="10.200.0.$((OCTET - 1))"
      break
    fi
    OCTET=$((OCTET + 4))
  done
fi

if [ -z "$CLIENT_IP" ]; then
  echo "[-] Pool IP subnet 10.200.0.0/24 penuh."
  exit 1
fi

# Simpan / perbarui kredensial
grep -v -E "^${USER_NAME} " "$USERS_FILE" > "${USERS_FILE}.tmp" || true
mv "${USERS_FILE}.tmp" "$USERS_FILE"
echo "${USER_NAME} ${USER_PASS}" >> "$USERS_FILE"
chmod 600 "$USERS_FILE"

# Tulis CCD router
{
  echo "ifconfig-push ${CLIENT_IP} ${PEER_IP}"
  if [ -n "$OLT_CIDR" ]; then
    NET_ADDR="${OLT_CIDR%/*}"
    PREFIX="${OLT_CIDR#*/}"
    MASK=""
    case "$PREFIX" in
      24) MASK="255.255.255.0" ;;
      25) MASK="255.255.255.128" ;;
      26) MASK="255.255.255.192" ;;
      27) MASK="255.255.255.224" ;;
      28) MASK="255.255.255.240" ;;
      29) MASK="255.255.255.248" ;;
      30) MASK="255.255.255.252" ;;
      16) MASK="255.255.0.0" ;;
      *) echo "[-] Prefix CIDR yang didukung: /16, /24.. /30"; exit 1 ;;
    esac
    echo "iroute ${NET_ADDR} ${MASK}"

    ROUTE_LINE="route ${NET_ADDR} ${MASK}"
    if ! grep -qxF "$ROUTE_LINE" "$SERVER_CONF"; then
      sed -i "/^# END OLT ROUTES/i ${ROUTE_LINE}" "$SERVER_CONF"
      systemctl restart openvpn-server@server
    fi
  fi
} > "$CCD_DIR/$USER_NAME"

VPS_IP=$(curl -4 -fsS ifconfig.me 2>/dev/null || hostname -I | awk '{print $1}')

echo "====================================================================="
echo " Router VPN terdaftar!"
echo "   Username      : ${USER_NAME}"
echo "   IP Router VPN : ${CLIENT_IP}   <-- Isi di dsBilling: Tambah Router"
echo "   IP VPS VPN    : 10.200.0.1     <-- Isi di MikroTik RADIUS / Host"
if [ -n "$OLT_CIDR" ]; then
echo "   Subnet OLT    : ${OLT_CIDR}    <-- Langsung isi IP lokal OLT"
fi
echo "====================================================================="
echo ""
echo "[Tempel di WinBox -> New Terminal untuk RouterOS v6]:"
echo "/interface ovpn-client add name=\"dsb-vpn-tunnel\" connect-to=\"${VPS_IP}\" port=1194 mode=ip user=\"${USER_NAME}\" password=\"${USER_PASS}\" certificate=none auth=sha1 cipher=aes256 disabled=no"
echo ""
echo "[Tempel di WinBox -> New Terminal untuk RouterOS v7]:"
echo "/interface ovpn-client add name=\"dsb-vpn-tunnel\" connect-to=\"${VPS_IP}\" port=1194 protocol=tcp mode=ip user=\"${USER_NAME}\" password=\"${USER_PASS}\" certificate=none auth=sha1 cipher=aes256-cbc verify-server-certificate=no disabled=no"
echo ""
EOF
chmod 755 /usr/local/bin/dsb-vpn-add

echo "[4/5] Membuka Firewall & Mengaktifkan IP Forwarding..."
cat <<'EOF' > /etc/sysctl.d/99-dsbilling-vpn.conf
net.ipv4.ip_forward=1
EOF
sysctl -p /etc/sysctl.d/99-dsbilling-vpn.conf >/dev/null

if command -v ufw >/dev/null 2>&1; then
  ufw allow 1194/tcp >/dev/null 2>&1 || true
  ufw allow in on tun0 >/dev/null 2>&1 || true
fi

echo "[5/5] Menjalankan Service OpenVPN..."
systemctl enable --now openvpn-server@server
systemctl restart openvpn-server@server

echo "====================================================================="
echo " OpenVPN Server AKTIF (TCP 1194 | ROS v6 & v7 Siap)"
echo "---------------------------------------------------------------------"
echo " Tambah router pertama dengan perintah:"
echo "   dsb-vpn-add router1 PasswordKuat123"
echo " Atau sekaligus routing subnet OLT di belakang router:"
echo "   dsb-vpn-add router1 PasswordKuat123 192.168.50.0/24"
echo "====================================================================="
