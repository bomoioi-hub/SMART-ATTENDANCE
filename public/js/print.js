// WebView pada aplikasi Android tidak memiliki window.print(); aplikasinya menyediakan AndroidApp.print().
window.addEventListener('load', () => (window.AndroidApp?.print ? window.AndroidApp.print() : window.print()));
