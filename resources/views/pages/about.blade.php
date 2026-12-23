<x-shop-layout :title="'Giới thiệu - '.config('app.name')"
    :description="'Giới thiệu về '.config('app.name').': cửa hàng chuyên iPhone cũ xách tay, giá công khai không mặc cả, chính sách bảo hành và đổi trả minh bạch trên website.'">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <nav aria-label="Đường dẫn" class="text-sm text-ink-soft mb-6">
            <a href="{{ route('home') }}" class="hover:text-brand transition">Trang chủ</a> /
            <span class="text-ink">Giới thiệu</span>
        </nav>

        <h1 class="font-bold text-3xl text-ink mb-6">Giới thiệu</h1>

        <div class="border border-line rounded-2xl bg-white shadow-sm p-6 sm:p-8 space-y-4 text-sm text-ink-soft leading-relaxed">
            <p>{{ config('app.name') }} là cửa hàng chuyên iPhone cũ xách tay, ra đời với mục tiêu đơn giản: mang đến trải nghiệm mua iPhone minh bạch, không cần mặc cả và luôn có chính sách hậu mãi rõ ràng.</p>
            <p>Chúng tôi tập trung vào một dòng sản phẩm duy nhất — iPhone — để hiểu rõ từng model, từng đời máy, giúp tư vấn đúng nhu cầu và ngân sách của khách thay vì chạy theo số lượng mặt hàng.</p>
            <p>Mọi máy đều được kiểm tra kỹ trước khi giao đến tay khách hàng, kèm chính sách bảo hành và đổi trả công khai ngay trên website — không có điều khoản ẩn.</p>
        </div>
    </div>
</x-shop-layout>
