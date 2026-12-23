<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The owner's answers of 23/12/2026: the shop sells used, hand-carried
 * iPhones, exchanges faulty ones for 12 months, ships free, and has
 * instalments switched off. Only the original sentences are swapped, so
 * what the owner has since rewritten stays.
 */
return new class extends Migration
{
    private const SWAPS = [
        'đổi trả theo [chính sách đổi trả](/chinh-sach/doi-tra), giao hàng toàn quốc. Nếu chưa đủ tiền, bạn có thể xem [chương trình trả góp](/tra-gop) hoặc [thu cũ đổi mới](/thu-cu-doi-moi) để bù một phần.' => '1 đổi 1 trong 12 tháng theo [chính sách đổi trả](/chinh-sach/doi-tra), miễn phí giao hàng toàn quốc. Máy tại cửa hàng là hàng cũ xách tay, đã kiểm tra trước khi lên kệ. Nếu chưa đủ tiền, bạn có thể xem [thu cũ đổi mới](/thu-cu-doi-moi) để bù một phần.',
        'Có trả góp được không?' => 'Máy tại phuonghihi là máy mới hay máy cũ?',
        'Có. phuonghihi hỗ trợ trả góp qua thẻ tín dụng và qua công ty tài chính, chi tiết ở trang trả góp.' => 'Là hàng cũ xách tay, đã qua sử dụng và được cửa hàng kiểm tra trước khi bán. Máy được bảo hành 12 tháng tại cửa hàng, 1 đổi 1 nếu lỗi phần cứng do nhà sản xuất.',
        ' Nếu khoản chênh lệch là thứ duy nhất cản bạn, xem thêm [trả góp](/tra-gop).' => ' Nếu khoản chênh lệch là thứ duy nhất cản bạn, xem thêm [thu cũ đổi mới](/thu-cu-doi-moi).',
        'có thể chia nhỏ bằng [trả góp](/tra-gop) để lấy đúng chiếc máy mình cần thay vì chọn bản thấp hơn rồi tiếc.' => 'có thể bù bằng [thu cũ đổi mới](/thu-cu-doi-moi) để lấy đúng chiếc máy mình cần thay vì chọn bản thấp hơn rồi tiếc.',
        ' Nếu vẫn muốn chia nhỏ khoản bù, ghép tiếp với [trả góp](/tra-gop).' => '',
        'Thu cũ đổi mới có kết hợp trả góp được không?' => 'Tiền thu máy cũ được trừ thế nào?',
        'Được. Tiền thu máy cũ trừ thẳng vào giá máy mới, phần chênh lệch còn lại có thể trả góp.' => 'Tiền thu máy cũ trừ thẳng vào giá chiếc máy bạn chọn, bạn chỉ trả phần chênh lệch còn lại.',
        'Toàn bộ máy tại cửa hàng đều được kiểm tra đủ năm hạng mục trên trước khi lên kệ,' => 'Máy tại cửa hàng là hàng cũ xách tay, được kiểm tra đủ năm hạng mục trên trước khi lên kệ,',
        'Tuỳ nơi bán. Tại phuonghihi máy đã qua sử dụng vẫn có bảo hành của cửa hàng, điều kiện ghi rõ trong chính sách bảo hành trên website.' => 'Tuỳ nơi bán. Tại phuonghihi, máy được cửa hàng bảo hành 12 tháng, 1 đổi 1 nếu lỗi phần cứng do nhà sản xuất. Điều kiện ghi rõ trong chính sách bảo hành trên website.',
        'Hai cách thường dùng: [trả góp](/tra-gop) để chia nhỏ theo tháng, hoặc [thu cũ đổi mới](/thu-cu-doi-moi) nếu trong nhà còn máy cũ không dùng tới. Hai cách này ghép được với nhau: lấy tiền máy cũ trừ vào giá, phần còn lại mới trả góp.' => 'Nếu trong nhà còn máy cũ không dùng tới, bạn có thể mang đi [thu cũ đổi mới](/thu-cu-doi-moi): tiền máy cũ trừ thẳng vào giá, bạn chỉ trả phần còn lại.',
        'Học sinh sinh viên có mua trả góp được không?' => 'Còn thiếu tiền thì có cách nào không?',
        'Được, nhưng hồ sơ trả góp qua công ty tài chính thường cần người đủ 18 tuổi và có giấy tờ tuỳ thân. Người chưa đủ tuổi cần người thân đứng tên.' => 'Có thể mang máy cũ đi thu cũ đổi mới, tiền thu máy trừ thẳng vào giá. Hoặc chọn đời máy thấp hơn một bậc nhưng giữ dung lượng từ 128GB.',
        'Giá niêm yết là giá bán máy, đã gồm bảo hành 12 tháng theo [chính sách bảo hành](/chinh-sach/bao-hanh). Phí giao hàng được tính riêng và hiện rõ ở bước thanh toán trước khi bạn đặt hàng, không phát sinh thêm khi nhận.' => 'Giá niêm yết là giá bán máy, đã gồm bảo hành 12 tháng theo [chính sách bảo hành](/chinh-sach/bao-hanh) và phí giao hàng toàn quốc. Bạn không phải trả thêm khoản nào khi nhận máy.',
        'Hai cách thường dùng là [trả góp](/tra-gop) để chia nhỏ theo tháng, áp dụng cho đơn từ 3 triệu, và [thu cũ đổi mới](/thu-cu-doi-moi) để lấy tiền máy cũ trừ thẳng vào giá. Ghép hai cách lại, nhiều khách lên được một tầm tiền cao hơn mà số tiền trả mỗi tháng vẫn nhẹ.' => 'Cách thường dùng là [thu cũ đổi mới](/thu-cu-doi-moi): lấy tiền máy cũ trừ thẳng vào giá, bạn chỉ trả phần chênh lệch để lên một tầm tiền cao hơn.',
        'Chưa. Phí giao hàng được tính riêng và hiện rõ ở bước thanh toán trước khi đặt hàng, không phát sinh thêm khoản nào khi nhận máy.' => 'Rồi. Cửa hàng miễn phí giao hàng toàn quốc, bạn không phải trả thêm khoản nào khi nhận máy.',
        'Tại phuonghihi, bảo hành 12 tháng được tính theo số IMEI' => 'Máy tại phuonghihi là hàng cũ xách tay, do chính cửa hàng bảo hành và 1 đổi 1 nếu lỗi phần cứng do nhà sản xuất. Thời hạn 12 tháng được tính theo số IMEI',
        'chọn màu an toàn, và giữ nguyên seal để món quà vẫn đổi được nếu chọn chưa đúng.' => 'chọn màu an toàn, và kiểm tra máy trước khi trao để món quà trọn vẹn.',
        'Quan trọng nhất là **đừng bóc seal và kích hoạt máy** trước khi trao quà, để còn đổi được nếu chọn chưa đúng.' => 'Quan trọng nhất là **hỏi khéo người nhận và kiểm tra máy trước khi trao quà**, vì máy không đổi được chỉ vì đổi ý về màu hay dung lượng.',
        '## Giữ quyền đổi máy nếu chọn chưa đúng' => '## Kiểm tra trước khi trao quà',
        'Theo [chính sách đổi trả](/chinh-sach/doi-tra) của phuonghihi, máy được đổi trả trong 7 ngày kể từ ngày nhận nếu còn nguyên seal, đủ hộp, phụ kiện và hoá đơn. Máy đã kích hoạt hoặc đã đăng nhập tài khoản thì không đổi trả được. Vì vậy:' => 'Theo [chính sách đổi trả](/chinh-sach/doi-tra) của phuonghihi, máy lỗi phần cứng do nhà sản xuất được 1 đổi 1 trong 12 tháng. Đổi ý về màu hoặc dung lượng thì không thuộc diện này. Vì vậy:',
        '- Giữ nguyên seal cho tới lúc trao quà.' => '- Mở máy kiểm tra ngoại hình, màn hình, camera và loa ngay khi nhận.',
        '- Nhắc người nhận kiểm tra màu và dung lượng trước khi bóc hộp.' => '- Đối chiếu màu và dung lượng với đơn đã đặt trước khi gói quà.',
        'Được trong 7 ngày kể từ ngày nhận nếu máy còn nguyên seal, đủ hộp, phụ kiện và hoá đơn. Máy đã kích hoạt hoặc đã đăng nhập tài khoản thì không đổi trả được.' => 'Không. Cửa hàng 1 đổi 1 trong 12 tháng khi máy lỗi phần cứng do nhà sản xuất, không áp dụng cho trường hợp đổi ý về màu. Nên hỏi khéo người nhận trước khi đặt.',
        'Bảo hành 12 tháng theo IMEI, đổi máy mới trong 30 ngày đầu nếu lỗi do nhà sản xuất, và những trường hợp không được bảo hành. Viết dạng hỏi đáp.' => 'Bảo hành 12 tháng theo IMEI, 1 đổi 1 trong suốt 12 tháng nếu lỗi do nhà sản xuất, và những trường hợp không được bảo hành. Viết dạng hỏi đáp.',
        'Trong 30 ngày đầu, nếu máy lỗi phần cứng do nhà sản xuất, cửa hàng đổi máy mới cùng model và cấu hình, không mất phí. Rơi vỡ, vào nước và máy đã sửa ở nơi không uỷ quyền thì không được bảo hành.' => 'Trong suốt 12 tháng đó, nếu máy lỗi phần cứng do nhà sản xuất, cửa hàng đổi máy khác cùng model, cùng cấu hình, tình trạng tương đương, không mất phí. Rơi vỡ, vào nước và máy đã sửa ở nơi khác thì không được bảo hành.',
        '## Đổi máy mới trong 30 ngày đầu là thế nào?' => '## 1 đổi 1 trong 12 tháng là thế nào?',
        'Nếu máy phát sinh lỗi phần cứng do nhà sản xuất trong 30 ngày đầu kể từ ngày mua, cửa hàng đổi cho bạn máy mới cùng model, cùng cấu hình mà không phát sinh chi phí.' => 'Nếu máy phát sinh lỗi phần cứng do nhà sản xuất trong 12 tháng kể từ ngày mua, cửa hàng đổi cho bạn máy khác cùng model, cùng cấu hình, tình trạng tương đương mà không phát sinh chi phí.',
        '> Chính sách 1 đổi 1 trong 30 ngày khác với đổi trả trong 7 ngày. Đổi trả trong 7 ngày áp dụng khi máy còn nguyên seal và bạn muốn đổi ý, còn 1 đổi 1 áp dụng khi máy đã dùng và bị lỗi do nhà sản xuất.' => '> Máy tại phuonghihi là hàng cũ xách tay nên máy đổi cũng là máy đã qua sử dụng, được kiểm tra như máy bán ra. 1 đổi 1 áp dụng khi máy lỗi, không áp dụng khi bạn đổi ý về màu hoặc dung lượng.',
        'Điều kiện đổi trả khi còn nguyên seal nằm ở [chính sách đổi trả](/chinh-sach/doi-tra).' => 'Điều kiện đầy đủ nằm ở [chính sách đổi trả](/chinh-sach/doi-tra).',
        '- Máy còn nguyên trạng, không bị can thiệp bởi bên thứ ba ngoài hệ thống bảo hành uỷ quyền.' => '- Máy còn nguyên trạng như lúc bán, chưa bị nơi khác mở ra sửa.',
        '- Máy đã sửa chữa hoặc thay linh kiện ở nơi không được uỷ quyền.' => '- Máy đã sửa chữa hoặc thay linh kiện ở nơi khác sau khi mua.',
        '- Pin hao mòn tự nhiên sau thời gian dài sử dụng. Trường hợp này áp dụng chính sách bảo hành pin riêng theo quy định của Apple.' => '- Pin hao mòn tự nhiên sau thời gian dài sử dụng.',
        '- Sửa chữa hoặc đổi máy, rồi bàn giao lại theo lịch hẹn.' => '- Lỗi thuộc diện bảo hành thì đổi máy, rồi bàn giao theo lịch hẹn.',
        '- Đừng mang máy đi sửa ở nơi không uỷ quyền khi còn trong thời hạn, kể cả lỗi nhỏ.' => '- Đừng mang máy đi sửa ở nơi khác khi còn trong thời hạn, kể cả lỗi nhỏ.',
        'iPhone lỗi trong tháng đầu có được đổi máy mới không?' => 'iPhone lỗi trong thời gian bảo hành có được đổi máy không?',
        'Có. Nếu máy lỗi phần cứng do nhà sản xuất trong 30 ngày đầu kể từ ngày mua, phuonghihi đổi máy mới cùng model và cấu hình, không mất phí.' => 'Có. Nếu máy lỗi phần cứng do nhà sản xuất trong 12 tháng kể từ ngày mua, phuonghihi đổi máy khác cùng model, cùng cấu hình, tình trạng tương đương, không mất phí.',
        '> Máy mới còn nguyên seal thì đừng vội bóc nếu chưa chắc chắn về màu và dung lượng. Máy đã kích hoạt không còn được đổi trả theo chính sách 7 ngày.' => '> Đối chiếu màu và dung lượng ngay lúc nhận. Giao sai so với đơn thì được hoàn tiền 100%, còn đổi ý thì không đổi được máy.',
        'Được nếu máy còn nguyên seal, đủ hộp, phụ kiện và hoá đơn, trong 7 ngày kể từ ngày nhận. Giao sai màu hoặc sai dung lượng so với đơn đặt hàng thì được hoàn tiền 100%.' => 'Giao sai màu hoặc sai dung lượng so với đơn đặt hàng thì được hoàn tiền 100%. Nếu giao đúng đơn mà bạn đổi ý về màu thì không đổi được.',
        'Giao hàng và thanh toán tại phuonghihi: COD, VNPay, trả góp' => 'Giao hàng và thanh toán tại phuonghihi: miễn phí ship, COD, VNPay',
        'Phí giao hàng theo khu vực, thời gian giao theo khu vực, ba cách thanh toán và điều kiện của từng cách, cùng cách tra cứu đơn hàng và nhận hoàn tiền nếu cần.' => 'Miễn phí giao hàng toàn quốc, thời gian giao theo khu vực, hai cách thanh toán và điều kiện của từng cách, cùng cách tra cứu đơn hàng và nhận hoàn tiền nếu cần.',
        'bạn có ba cách trả tiền: thanh toán khi nhận hàng, thanh toán online qua VNPay, hoặc trả góp cho đơn từ 3 triệu đồng. Phí giao hàng từ 20.000đ đến 35.000đ tuỳ khu vực, hiện rõ trước khi đặt.' => 'bạn có hai cách trả tiền: thanh toán khi nhận hàng, hoặc thanh toán online qua VNPay. Cửa hàng miễn phí giao hàng toàn quốc.',
        'Hà Nội và TP. Hồ Chí Minh 20.000đ; Đà Nẵng, Hải Phòng, Cần Thơ, Huế 25.000đ; các tỉnh thành khác 35.000đ. Phí này hiện ở bước thanh toán trước khi bạn bấm đặt hàng, và không phát sinh thêm bất kỳ khoản nào khi nhận máy.' => 'Miễn phí cho mọi đơn hàng, mọi tỉnh thành. Số tiền ở bước thanh toán là số tiền cuối cùng, không phát sinh thêm khoản nào khi nhận máy.',
        '> Với máy mới còn nguyên seal, kiểm tra ngoại hình hộp, seal và phụ kiện là đủ. Đừng kích hoạt máy ngay trước mặt nhân viên giao hàng nếu chưa chắc chắn về màu và dung lượng, vì máy đã kích hoạt không còn được đổi trả theo chính sách 7 ngày.' => '> Máy là hàng đã qua sử dụng, nên hãy xem kỹ ngoại hình, màu và dung lượng trước khi trả tiền. Giao sai so với đơn thì bạn được hoàn tiền 100%.',
        "## Cách 3: Trả góp\nÁp dụng cho đơn từ 3.000.000đ, qua thẻ tín dụng Visa hoặc Mastercard, hoặc qua công ty tài chính liên kết. Không cần chứng minh thu nhập và được xét duyệt trong ngày. Tính trước số tiền mỗi tháng ở [trang trả góp](/tra-gop), rồi liên hệ cửa hàng để làm hồ sơ.\n" => '',
        'Máy còn nguyên seal, đủ hộp, phụ kiện và hoá đơn được đổi trả trong 7 ngày kể từ ngày nhận. Giao sai sản phẩm,' => 'Máy lỗi phần cứng do nhà sản xuất được 1 đổi 1 trong 12 tháng kể từ ngày mua. Giao sai sản phẩm,',
        'Từ 20.000đ đến 35.000đ tuỳ khu vực: Hà Nội và TP. Hồ Chí Minh 20.000đ, Đà Nẵng, Hải Phòng, Cần Thơ, Huế 25.000đ, nơi khác 35.000đ. Phí hiện rõ ở bước thanh toán trước khi đặt hàng và không phát sinh thêm khi nhận máy.' => 'Miễn phí. Cửa hàng miễn phí giao hàng cho mọi đơn hàng trên toàn quốc, không phát sinh thêm khoản nào khi nhận máy.',
        'bạn chọn máy mới và phần chênh lệch là số tiền phải bù.' => 'bạn chọn máy đang bán tại cửa hàng và phần chênh lệch là số tiền phải bù.',
        '## Xem trước giá máy mới' => '## Xem trước giá máy muốn đổi',
        'Nếu rơi vào một trong ba trường hợp này, xem hướng chọn máy mới theo ngân sách ở bài [nên mua iPhone nào](/tin-tuc/nen-mua-iphone-nao-2026).' => 'Cửa hàng chỉ bán máy cũ xách tay, nên nếu rơi vào hai trường hợp đầu, bạn nên tìm mua máy mới ở nơi khác. Còn nếu vấn đề chỉ là người bán, hãy chọn nơi có cửa hàng cố định và bảo hành bằng văn bản.',
        'giá niêm yết công khai theo từng tình trạng máy.' => 'giá niêm yết công khai trên website.',
        '## Máy mới và máy đã qua sử dụng chênh nhau thế nào?' => '## Pin và ngoại hình của máy xem ở đâu?',
        'Cùng một mẫu máy, bản đã qua sử dụng luôn rẻ hơn bản mới, mức chênh tuỳ tình trạng pin và ngoại hình. Khi xem giá máy đã qua sử dụng, hãy đọc kỹ phần mô tả trên trang chi tiết thay vì chỉ nhìn con số, vì hai máy chênh nhau vài trăm nghìn có thể khác nhau khá nhiều về pin.' => 'Máy tại phuonghihi là hàng cũ xách tay. Giá trên website niêm yết theo đời máy, dung lượng và màu. Muốn biết dung lượng pin và ngoại hình của đúng chiếc máy bạn định mua, hãy gọi hotline hoặc xem máy tại cửa hàng trước khi chốt.',
        'không kiểm tra lúc nhận, chỉ hỏi tiền góp mỗi tháng, quên mật khẩu Apple Account.' => 'không kiểm tra lúc nhận, không hỏi rõ bảo hành, quên mật khẩu Apple Account.',
        'không kiểm tra máy lúc nhận, chỉ hỏi số tiền góp mỗi tháng, và quên' => 'không kiểm tra máy lúc nhận, không hỏi rõ bảo hành, và quên',
        '## Lỗi 4: Chỉ hỏi số tiền trả góp mỗi tháng' => '## Lỗi 4: Không hỏi rõ bảo hành trước khi trả tiền',
        '"Mỗi tháng góp bao nhiêu" là câu hỏi đầu tiên của hầu hết người mua trả góp, nhưng lại là câu ít quan trọng nhất. Hai gói cùng mức góp mỗi tháng có thể chênh nhau vài triệu ở tổng số tiền phải trả.' => 'Nhiều người so giá rất kỹ nhưng quên hỏi ai bảo hành, bảo hành bao lâu và máy lỗi thì được sửa hay được đổi. Với máy cũ, câu trả lời đáng giá hơn vài trăm nghìn chênh lệch.',
        'Cách tránh: luôn hỏi tổng số tiền đến hết kỳ, phí chuyển đổi hoặc phí hồ sơ, và phạt trả chậm. So sánh hai hình thức trả góp phổ biến trong bài [trả góp qua thẻ tín dụng hay công ty tài chính](/tin-tuc/tra-gop-the-tin-dung-hay-cong-ty-tai-chinh).' => 'Cách tránh: đọc điều kiện bằng văn bản trước khi trả tiền và giữ hoá đơn có số IMEI. Tại phuonghihi, máy được bảo hành 12 tháng, 1 đổi 1 nếu lỗi phần cứng do nhà sản xuất, chi tiết ở [chính sách bảo hành](/chinh-sach/bao-hanh).',
        'Lỗi do rơi vỡ, vào nước hoặc sửa ở nơi không uỷ quyền thì không được bảo hành.' => 'Lỗi do rơi vỡ, vào nước hoặc đã sửa ở nơi khác sau khi mua thì không được bảo hành.',
        'Trước khi gửi, hãy sao lưu dữ liệu và ghi lại mật khẩu Apple Account, vì một số trường hợp cần khôi phục máy.' => 'Trước khi gửi, hãy sao lưu dữ liệu và đăng xuất Apple Account, vì máy lỗi sẽ được đổi bằng máy khác và dữ liệu không tự chuyển sang.',
        'Nếu người mua là học sinh còn nhỏ và ở nhà không ai xử lý được khi máy trục trặc, nên chọn máy mới cho yên tâm.' => 'Máy tại phuonghihi đều là hàng cũ xách tay, được bảo hành 12 tháng và 1 đổi 1 nếu lỗi phần cứng do nhà sản xuất.',
        'Máy mới phù hợp hơn khi người dùng là học sinh nhỏ tuổi.' => 'Tại phuonghihi chỉ có máy cũ xách tay, bảo hành 12 tháng.',
        'sai dung lượng hoặc lỗi ngay khi mở hộp thì được hoàn tiền 100%.' => 'sai dung lượng, hoặc máy lỗi ngay khi mở hộp và bạn báo trong 48 giờ đầu, thì được hoàn tiền 100%.',
        '(/chinh-sach/bao-hanh) vì có trường hợp được xử lý miễn phí.' => '(/chinh-sach/bao-hanh): pin hao mòn tự nhiên không thuộc diện bảo hành, còn lỗi phần cứng do nhà sản xuất thì được 1 đổi 1.',
        'và bạn vẫn được kiểm tra lại khi nhận hàng theo [chính sách đổi trả](/chinh-sach/doi-tra).' => 'và với đơn COD, bạn được mở hộp kiểm tra trước khi trả tiền theo [chính sách vận chuyển](/chinh-sach/van-chuyen).',
        'Bạn vẫn được kiểm tra lại khi nhận hàng theo [chính sách đổi trả](/chinh-sach/doi-tra), và máy' => 'Với đơn COD, bạn được mở hộp kiểm tra trước khi trả tiền theo [chính sách vận chuyển](/chinh-sach/van-chuyen), và máy',
        'Không. Từ iPhone 12 trở đi, hộp máy chỉ có cáp sạc, nên nên mua thêm củ sạc cổng USB-C nếu tặng quà.' => 'Không. Từ iPhone 12 trở đi, Apple không còn kèm củ sạc, vì vậy hãy mua thêm củ sạc cổng USB-C nếu tặng quà. Máy tại cửa hàng là hàng cũ, bạn nên hỏi trước phụ kiện đi kèm khi đặt.',
        '## Chưa đủ tiền một lần thì làm sao?' => '## Chưa đủ tiền thì làm sao?',
        '## Chưa chọn được máy mới?' => '## Chưa chọn được máy để đổi?',
    ];

    private const INSTALMENT_POSTS = ['mua-iphone-tra-gop-can-giay-to-gi', 'tra-gop-the-tin-dung-hay-cong-ty-tai-chinh'];

    public function up(): void
    {
        foreach (DB::table('posts')->get(['id', 'title', 'excerpt', 'body', 'faqs']) as $post) {
            $faqs = json_decode((string) $post->faqs, true);

            if (is_array($faqs)) {
                foreach ($faqs as &$faq) {
                    $answer = strtr($faq['answer'] ?? '', self::SWAPS);

                    // A question only moves together with its seeded answer:
                    // the owner's own answer would not fit the new question.
                    if ($answer !== ($faq['answer'] ?? '')) {
                        $faq = ['question' => strtr($faq['question'] ?? '', self::SWAPS), 'answer' => $answer] + $faq;
                    }
                }
                unset($faq);
            }

            DB::table('posts')->where('id', $post->id)->update([
                'title' => strtr((string) $post->title, self::SWAPS),
                'excerpt' => strtr((string) $post->excerpt, self::SWAPS),
                // The admin form saves line breaks as \r\n.
                'body' => strtr(str_replace("\r\n", "\n", (string) $post->body), self::SWAPS),
                'faqs' => is_array($faqs) ? json_encode($faqs) : $post->faqs,
            ]);
        }

        DB::table('posts')->whereIn('slug', self::INSTALMENT_POSTS)->update(['status' => 'draft']);
    }

    public function down(): void
    {
        // Text fix only; the old terms no longer apply, nothing to restore.
    }
};
