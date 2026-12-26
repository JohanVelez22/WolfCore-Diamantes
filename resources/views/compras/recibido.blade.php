{{-- WCD-REQ-007: artículo de otra sede elegido para vender, separar o abonar. Lo lee assets/js/consultaCompras.js mientras no se cambie el número. --}}
<input type="hidden" id="compra_recibida" value="{{ (int) $recibido }}" data-numero="{{ $numeroCompra }}">
