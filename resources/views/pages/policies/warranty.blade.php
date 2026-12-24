<x-policy-page title="Chính sách bảo hành"
    :description="'Chính sách bảo hành iPhone tại '.config('app.name').': thời hạn bảo hành, trường hợp được bảo hành, trường hợp từ chối và cách gửi máy bảo hành.'">
    <div>
        <h2>Thời hạn bảo hành</h2>
        <p>12 tháng kể từ ngày mua, do cửa hàng trực tiếp bảo hành, tính theo số IMEI ghi trên hoá đơn. Thời hạn bảo hành được tra cứu công khai ở trang <a href="{{ route('warranty.create') }}" class="text-brand hover:text-brand-dark font-medium">Tra cứu bảo hành</a>, tại quầy hoặc qua hotline, không cần giữ hoá đơn giấy.</p>
    </div>

    <div>
        <h2>Điều kiện được bảo hành</h2>
        <ul>
            <li>Lỗi phần cứng phát sinh trong quá trình sử dụng bình thường, do nhà sản xuất.</li>
            <li>Máy còn nguyên trạng như lúc bán, chưa bị nơi khác mở ra sửa.</li>
            <li>IMEI trên máy trùng khớp với IMEI trên hoá đơn/phiếu bảo hành.</li>
        </ul>
    </div>

    <div>
        <h2>Không áp dụng bảo hành</h2>
        <ul>
            <li>Rơi vỡ, cấn móp, vào nước, cháy nổ do tác động ngoại lực.</li>
            <li>Máy đã sửa chữa, thay linh kiện ở nơi khác sau khi mua.</li>
            <li>Hao mòn tự nhiên của pin sau thời gian dài sử dụng.</li>
        </ul>
    </div>

    <div>
        <h2>1 đổi 1 trong 12 tháng</h2>
        <p>Nếu phát sinh lỗi phần cứng do nhà sản xuất trong 12 tháng kể từ ngày mua, cửa hàng đổi máy khác cùng model, cùng cấu hình, tình trạng tương đương mà không phát sinh chi phí.</p>
    </div>

    <div>
        <h2>Quy trình bảo hành</h2>
        <ul>
            <li>Sao lưu dữ liệu và đăng xuất Apple Account trước khi gửi máy.</li>
            <li>Mang máy đến cửa hàng hoặc gửi qua đơn vị vận chuyển kèm hoá đơn/mã đơn hàng.</li>
            <li>Kiểm tra và báo tình trạng máy trong vòng 24-48 giờ làm việc.</li>
            <li>Lỗi thuộc diện bảo hành thì đổi máy và bàn giao theo lịch hẹn.</li>
        </ul>
    </div>
</x-policy-page>
