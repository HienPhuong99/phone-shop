<?php

namespace App\Services;

class ShippingService
{
    /**
     * The 34 Vietnamese provinces/cities (after the July 2025 merger that
     * consolidated the previous 63 units), for the checkout address form.
     *
     * @var list<string>
     */
    public const PROVINCES = [
        'An Giang', 'Bắc Ninh', 'Cà Mau', 'Cao Bằng', 'Đắk Lắk', 'Điện Biên',
        'Đồng Nai', 'Đồng Tháp', 'Gia Lai', 'Hà Tĩnh', 'Hưng Yên', 'Khánh Hòa',
        'Lai Châu', 'Lạng Sơn', 'Lào Cai', 'Lâm Đồng', 'Nghệ An', 'Ninh Bình',
        'Phú Thọ', 'Quảng Ngãi', 'Quảng Ninh', 'Quảng Trị', 'Sơn La',
        'Tây Ninh', 'Thái Nguyên', 'Thanh Hóa', 'Tuyên Quang', 'Vĩnh Long',
        'Thành phố Hà Nội', 'Thành phố Hải Phòng', 'Thành phố Đà Nẵng',
        'Thành phố Cần Thơ', 'Thành phố Huế', 'Thành phố Hồ Chí Minh',
    ];

    /**
     * Shipping is free nationwide. One number for the checkout page and the
     * stored order; older orders keep the fee they were placed with.
     */
    public const FEE = 0;
}
