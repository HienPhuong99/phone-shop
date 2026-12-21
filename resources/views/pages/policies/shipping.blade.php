<x-policy-page title="Chính sách vận chuyển & thanh toán"
    description="Chính sách vận chuyển và thanh toán tại phuonghihi: phí ship theo khu vực, thời gian giao hàng, các hình thức thanh toán gồm COD và VNPay.">
    <div>
        <h2>Phí vận chuyển</h2>
        {{-- Read from ShippingService, the same numbers checkout charges. --}}
        <ul>
            <li>Hà Nội và TP. Hồ Chí Minh: {{ number_format(\App\Services\ShippingService::TIER_1_FEE, 0, ',', '.') }}đ.</li>
            <li>Đà Nẵng, Hải Phòng, Cần Thơ, Huế: {{ number_format(\App\Services\ShippingService::TIER_2_FEE, 0, ',', '.') }}đ.</li>
            <li>Các tỉnh thành khác: {{ number_format(\App\Services\ShippingService::TIER_3_FEE, 0, ',', '.') }}đ.</li>
        </ul>
        <p class="mt-3">Phí hiển thị rõ ở bước thanh toán trước khi khách đặt hàng — không phát sinh thêm phí khi nhận.</p>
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
            <li><span class="font-medium text-ink">VNPay</span> — thẻ ATM nội địa, thẻ quốc tế Visa/Mastercard, hoặc quét mã QR.</li>
        </ul>
    </div>
</x-policy-page>
