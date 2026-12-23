<x-policy-page title="Chính sách vận chuyển & thanh toán"
    :description="'Chính sách vận chuyển và thanh toán tại '.config('app.name').': miễn phí vận chuyển toàn quốc, thời gian giao hàng và các hình thức thanh toán.'">
    <div>
        <h2>Phí vận chuyển</h2>
        <p>Miễn phí vận chuyển toàn quốc cho mọi đơn hàng. Số tiền ở bước thanh toán là số tiền cuối cùng, không phát sinh thêm phí khi nhận.</p>
    </div>

    <div>
        <h2>Thời gian giao hàng</h2>
        <ul>
            <li>Nội thành: 2-4 giờ làm việc kể từ khi xác nhận đơn.</li>
            <li>Tỉnh thành khác: 1-3 ngày làm việc qua đối tác vận chuyển.</li>
        </ul>
    </div>

    <div>
        <h2>Đồng kiểm khi nhận hàng</h2>
        <p>Khách được mở hộp kiểm tra ngoại hình, phụ kiện đi kèm trước khi thanh toán với đơn hàng chọn phương thức COD.</p>
    </div>

    <div>
        <h2>Phương thức thanh toán</h2>
        <ul>
            <li><span class="font-medium text-ink">Thanh toán khi nhận hàng (COD)</span> — thanh toán tiền mặt trực tiếp cho nhân viên giao hàng.</li>
            @if (app(\App\Services\VnpayService::class)->isEnabled())
                <li><span class="font-medium text-ink">VNPay</span> — thẻ ATM nội địa, thẻ quốc tế Visa/Mastercard, hoặc quét mã QR.</li>
            @endif
        </ul>
    </div>
</x-policy-page>
