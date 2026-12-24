<x-policy-page title="Chính sách bảo mật thông tin"
    :description="'Chính sách bảo mật của '.config('app.name').': thông tin nào được thu thập, dùng vào việc gì, chia sẻ với ai và cách khách hàng yêu cầu xoá dữ liệu.'">
    <div>
        <h2>Thông tin thu thập</h2>
        <p>Họ tên, số điện thoại, địa chỉ giao hàng khi bạn đặt hàng hoặc tạo tài khoản; số IMEI của máy đã bán để bảo hành. Trang tra cứu bảo hành chỉ hiện tên máy và thời hạn, không hiện thông tin người mua. Chúng tôi không yêu cầu thông tin thẻ ngân hàng{{ app(\App\Services\VnpayService::class)->isEnabled() ? ' — mọi giao dịch thẻ được xử lý trực tiếp qua cổng thanh toán VNPay' : '' }}.</p>
    </div>

    <div>
        <h2>Mục đích sử dụng</h2>
        <ul>
            <li>Xử lý và giao đơn hàng đến đúng địa chỉ khách cung cấp.</li>
            <li>Liên hệ xác nhận đơn hàng, hỗ trợ bảo hành, đổi trả.</li>
            <li>Không dùng cho mục đích quảng cáo, không bán/cho thuê dữ liệu cho bên thứ ba.</li>
        </ul>
    </div>

    <div>
        <h2>Chia sẻ thông tin</h2>
        <p>Chỉ chia sẻ với đơn vị vận chuyển (để giao hàng){{ app(\App\Services\VnpayService::class)->isEnabled() ? ' và cổng thanh toán VNPay (để xử lý giao dịch)' : '' }}, giới hạn ở thông tin cần thiết để hoàn tất đơn hàng.</p>
    </div>

    <div>
        <h2>Quyền của bạn</h2>
        <p>Bạn có thể yêu cầu xem, chỉnh sửa hoặc xoá thông tin cá nhân đã cung cấp bất kỳ lúc nào qua trang <a href="{{ route('pages.contact') }}" class="text-brand hover:text-brand-dark font-medium">Liên hệ</a> hoặc mục Hồ sơ trong tài khoản.</p>
    </div>
</x-policy-page>
