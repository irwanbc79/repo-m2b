{{-- =========================================================================
     MOBILE BOTTOM NAVIGATION BAR (iPhone / Android PWA < 1024px)
     Role-aware 5-tab bar + Web Push PWA Registration & Notification Helper
     ========================================================================= --}}
@php
    $user = auth()->user();
    $canSeeChatWa = $user && $user->hasPermission('dashboard.view') && !$user->hasRole(['auditor', 'konsultan_pajak']);
    $canSeeShipment = $user && $user->hasPermission('shipment.view') && !$user->hasRole('konsultan_pajak');
    $canSeeAttendance = $user && !$user->hasRole(['auditor', 'konsultan_pajak']);
    $mobileWaUnread = $canSeeChatWa ? ($moraLeadCount ?? \App\Models\MoraLeadNotification::whereNull('read_at')->count()) : 0;
@endphp

<nav class="m2b-bottom-nav" aria-label="Navigasi Mobile M2B">
    @if($canSeeChatWa)
        <a href="{{ route('admin.mora-leads') }}"
           class="m2b-bnav-item {{ request()->routeIs('admin.mora-leads') ? 'is-active' : '' }}">
            <span class="m2b-bnav-ico">
                💬
                @if($mobileWaUnread > 0)
                    <span class="m2b-bnav-badge">{{ $mobileWaUnread > 9 ? '9+' : $mobileWaUnread }}</span>
                @endif
            </span>
            <span class="m2b-bnav-lbl">Chat WA</span>
        </a>
    @else
        <a href="{{ route('admin.dashboard') }}"
           class="m2b-bnav-item {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
            <span class="m2b-bnav-ico">🏠</span>
            <span class="m2b-bnav-lbl">Home</span>
        </a>
    @endif

    @if($canSeeShipment)
        <a href="{{ route('admin.shipments.index') }}"
           class="m2b-bnav-item {{ request()->routeIs('admin.shipments*') ? 'is-active' : '' }}">
            <span class="m2b-bnav-ico">📦</span>
            <span class="m2b-bnav-lbl">Shipment</span>
        </a>

        <a href="{{ route('admin.field-docs.index') }}"
           class="m2b-bnav-item {{ request()->routeIs('admin.field-docs*') ? 'is-active' : '' }}">
            <span class="m2b-bnav-ico">📸</span>
            <span class="m2b-bnav-lbl">Lapangan</span>
        </a>
    @elseif($user && $user->hasRole('konsultan_pajak'))
        <a href="{{ route('admin.tax-notes.index') }}"
           class="m2b-bnav-item {{ request()->routeIs('admin.tax-notes*') ? 'is-active' : '' }}">
            <span class="m2b-bnav-ico">⚖️</span>
            <span class="m2b-bnav-lbl">Pajak</span>
        </a>
        <a href="{{ route('admin.invoices.index') }}"
           class="m2b-bnav-item {{ request()->routeIs('admin.invoices*') ? 'is-active' : '' }}">
            <span class="m2b-bnav-ico">🧾</span>
            <span class="m2b-bnav-lbl">Invoice</span>
        </a>
    @endif

    @if($canSeeAttendance)
        <a href="{{ route('staff.attendance') }}"
           class="m2b-bnav-item {{ request()->routeIs('staff.attendance') ? 'is-active' : '' }}">
            <span class="m2b-bnav-ico">📍</span>
            <span class="m2b-bnav-lbl">Presensi</span>
        </a>
    @endif

    <button type="button"
            onclick="window.dispatchEvent(new CustomEvent('toggle-sidebar'))"
            class="m2b-bnav-item">
        <span class="m2b-bnav-ico">☰</span>
        <span class="m2b-bnav-lbl">Lainnya</span>
    </button>
</nav>

<script>
(function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const rawData = window.atob(base64);
        const outputArray = new Uint8Array(rawData.length);
        for (let i = 0; i < rawData.length; ++i) {
            outputArray[i] = rawData.charCodeAt(i);
        }
        return outputArray;
    }

    window.m2bPushHelper = {
        swRegistration: null,
        publicKey: '',
        enabled: false,

        isIos() {
            return /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
        },

        isStandalone() {
            return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        },

        async init() {
            if (!('serviceWorker' in navigator)) return { supported: false };
            try {
                this.swRegistration = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
                const res = await fetch('/admin/push/config', { headers: { 'Accept': 'application/json' } });
                if (res.ok) {
                    const cfg = await res.json();
                    this.enabled = !!cfg.enabled;
                    this.publicKey = cfg.public_key || '';
                }
                const existingSub = ('PushManager' in window)
                    ? await this.swRegistration.pushManager.getSubscription()
                    : null;
                return {
                    supported: ('PushManager' in window) && ('Notification' in window),
                    enabled: this.enabled,
                    subscribed: !!existingSub,
                    permission: ('Notification' in window) ? Notification.permission : 'denied',
                    needsIosHomeScreen: this.isIos() && !this.isStandalone(),
                };
            } catch (e) {
                return { supported: false, error: e.message };
            }
        },

        async subscribe() {
            if (!this.swRegistration) {
                await this.init();
            }
            if (!this.enabled || !this.publicKey) {
                throw new Error('Server Web Push belum dikonfigurasi (VAPID key kosong).');
            }
            if (!('Notification' in window) || !('PushManager' in window)) {
                throw new Error('Browser ini belum mendukung Web Push. Di iPhone, tambahkan ke Home Screen dulu.');
            }
            const perm = await Notification.requestPermission();
            if (perm !== 'granted') {
                throw new Error('Izin notifikasi ditolak. Aktifkan di Pengaturan perangkat.');
            }
            let sub = await this.swRegistration.pushManager.getSubscription();
            if (!sub) {
                sub = await this.swRegistration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(this.publicKey),
                });
            }
            const json = sub.toJSON();
            const resp = await fetch('/admin/push/subscribe', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    endpoint: json.endpoint,
                    keys: json.keys,
                    content_encoding: 'aes128gcm',
                }),
            });
            if (!resp.ok) {
                throw new Error('Gagal menyimpan langganan notifikasi.');
            }
            return true;
        },

        async sendTest() {
            const resp = await fetch('/admin/push/test', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            return resp.ok;
        },
    };

    // Daftarkan service worker otomatis saat halaman dimuat
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
        });
        navigator.serviceWorker.addEventListener('message', (event) => {
            if (event.data && event.data.type === 'm2b-open-url' && event.data.url) {
                window.location.href = event.data.url;
            }
        });
    }
})();
</script>
