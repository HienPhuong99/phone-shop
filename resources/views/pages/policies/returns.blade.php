<x-policy-page title="Chính sách đổi trả & hoàn tiền"
    :description="'Chính sách đổi trả và hoàn tiền của '.config('app.name').': 1 đổi 1 trong 12 tháng khi máy lỗi phần cứng, điều kiện máy được đổi, trường hợp hoàn tiền và thời gian hoàn.'">
    <div>
        <h2>1 đổi 1 trong 12 tháng</h2>
        <p>Máy lỗi phần cứng do nhà sản xuất trong 12 tháng kể từ ngày mua được đổi máy khác cùng model, cùng cấu hình, tình trạng tương đương, không mất phí. Máy tại cửa hàng là hàng cũ xách tay nên máy đổi cũng là máy đã qua sử dụng, được kiểm tra như máy bán ra.</p>
    </div>

    <div>
        <h2>Hoàn tiền 100%</h2>
        <ul>
            <li>Giao sai sản phẩm, sai màu, sai dung lượng so với đơn đặt hàng.</li>
            <li>Sản phẩm lỗi ngay khi mở hộp (báo cho cửa hàng trong 48 giờ đầu).</li>
            <li>Đơn hàng bị huỷ trước khi giao mà khách đã thanh toán online.</li>
        </ul>
        <p class="mt-2">Tiền hoàn về đúng phương thức thanh toán ban đầu trong 3-7 ngày làm việc.</p>
    </div>

    <div>
        <h2>Không áp dụng đổi máy</h2>
        <ul>
            <li>Đổi ý về màu, dung lượng hoặc đời máy khi cửa hàng đã giao đúng đơn.</li>
            <li>Rơi vỡ, cấn móp, vào nước do quá trình sử dụng của khách.</li>
            <li>Máy đã sửa chữa, thay linh kiện ở nơi khác sau khi mua.</li>
            <li>Hao mòn tự nhiên của pin sau thời gian dài sử dụng.</li>
        </ul>
    </div>

    <div>
        <h2>Cách yêu cầu đổi trả</h2>
        <p>Gọi hotline hoặc gửi email ở trang <a href="{{ route('pages.contact') }}" class="text-brand hover:text-brand-dark font-medium">Liên hệ</a>, kèm mã đơn hàng, cửa hàng phản hồi trong vòng 24 giờ làm việc.</p>
    </div>
</x-policy-page>
