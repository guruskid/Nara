<?php

namespace App\Enums;

enum Currency: string
{
    case NGN = 'NGN';
    case USD = 'USD';
    case GBP = 'GBP';
    case EUR = 'EUR';
    case GHS = 'GHS';
    case KES = 'KES';
    case ZAR = 'ZAR';
    case XOF = 'XOF';
    case XAF = 'XAF';
    case EGP = 'EGP';
    case MAD = 'MAD';
    case TZS = 'TZS';
    case UGX = 'UGX';
    case RWF = 'RWF';
    case ZMW = 'ZMW';
    case MZN = 'MZN';
    case BWP = 'BWP';
    case NAD = 'NAD';
    case MWK = 'MWK';
    case AOA = 'AOA';
    case ETB = 'ETB';
    case DZD = 'DZD';
    case TND = 'TND';
    case LYD = 'LYD';
    case SDG = 'SDG';
    case SSP = 'SSP';
    case SOS = 'SOS';
    case DJF = 'DJF';
    case ERN = 'ERN';
    case GMD = 'GMD';
    case GNF = 'GNF';
    case LRD = 'LRD';
    case SLE = 'SLE';
    case CVE = 'CVE';
    case STN = 'STN';
    case MRU = 'MRU';
    case CDF = 'CDF';
    case BIF = 'BIF';
    case KMF = 'KMF';
    case MGA = 'MGA';
    case MUR = 'MUR';
    case SCR = 'SCR';
    case SZL = 'SZL';
    case LSL = 'LSL';
    case ZWL = 'ZWL';

    public function precision(): int
    {
        return match ($this) {
            self::XOF, self::XAF, self::UGX, self::RWF, self::DJF, self::GNF, self::KMF, self::BIF => 0,
            default => 2,
        };
    }

    public function symbol(): string
    {
        return match ($this) {
            self::NGN => '₦',
            self::USD => '$',
            self::GBP => '£',
            self::EUR => '€',
            self::GHS => 'GH₵',
            self::KES => 'KSh',
            self::ZAR => 'R',
            self::XOF, self::XAF => 'CFA',
            self::EGP => 'E£',
            self::MAD => 'DH',
            self::TZS => 'TSh',
            self::UGX => 'USh',
            self::RWF => 'FRw',
            self::ZMW => 'ZK',
            self::MZN => 'MT',
            self::BWP => 'P',
            self::NAD, self::SZL, self::LSL => 'L',
            self::MWK => 'MK',
            self::AOA => 'Kz',
            self::ETB => 'Br',
            self::DZD => 'DA',
            self::TND => 'DT',
            self::LYD => 'LD',
            self::SDG, self::SSP => '£',
            self::SOS => 'Sh',
            self::DJF => 'Fdj',
            self::ERN => 'Nfk',
            self::GMD => 'D',
            self::GNF => 'FG',
            self::LRD => 'L$',
            self::SLE => 'Le',
            self::CVE => 'Esc',
            self::STN => 'Db',
            self::MRU => 'UM',
            self::CDF => 'FC',
            self::BIF => 'FBu',
            self::KMF => 'CF',
            self::MGA => 'Ar',
            self::MUR => '₨',
            self::SCR => '₨',
            self::ZWL => 'Z$',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::NGN => 'Nigerian Naira',
            self::USD => 'United States Dollar',
            self::GBP => 'British Pound',
            self::EUR => 'Euro',
            self::GHS => 'Ghanaian Cedi',
            self::KES => 'Kenyan Shilling',
            self::ZAR => 'South African Rand',
            self::XOF => 'West African CFA Franc',
            self::XAF => 'Central African CFA Franc',
            self::EGP => 'Egyptian Pound',
            self::MAD => 'Moroccan Dirham',
            self::TZS => 'Tanzanian Shilling',
            self::UGX => 'Ugandan Shilling',
            self::RWF => 'Rwandan Franc',
            self::ZMW => 'Zambian Kwacha',
            self::MZN => 'Mozambican Metical',
            self::BWP => 'Botswana Pula',
            self::NAD => 'Namibian Dollar',
            self::MWK => 'Malawian Kwacha',
            self::AOA => 'Angolan Kwanza',
            self::ETB => 'Ethiopian Birr',
            self::DZD => 'Algerian Dinar',
            self::TND => 'Tunisian Dinar',
            self::LYD => 'Libyan Dinar',
            self::SDG => 'Sudanese Pound',
            self::SSP => 'South Sudanese Pound',
            self::SOS => 'Somali Shilling',
            self::DJF => 'Djiboutian Franc',
            self::ERN => 'Eritrean Nakfa',
            self::GMD => 'Gambian Dalasi',
            self::GNF => 'Guinean Franc',
            self::LRD => 'Liberian Dollar',
            self::SLE => 'Sierra Leonean Leone',
            self::CVE => 'Cape Verdean Escudo',
            self::STN => 'São Tomé Dobra',
            self::MRU => 'Mauritanian Ouguiya',
            self::CDF => 'Congolese Franc',
            self::BIF => 'Burundian Franc',
            self::KMF => 'Comorian Franc',
            self::MGA => 'Malagasy Ariary',
            self::MUR => 'Mauritian Rupee',
            self::SCR => 'Seychellois Rupee',
            self::SZL => 'Eswatini Lilangeni',
            self::LSL => 'Lesotho Loti',
            self::ZWL => 'Zimbabwean Dollar',
        };
    }

    public function flag(): string
    {
        return match ($this) {
            self::NGN => '🇳🇬',
            self::USD => '🇺🇸',
            self::GBP => '🇬🇧',
            self::EUR => '🇪🇺',
            self::GHS => '🇬🇭',
            self::KES => '🇰🇪',
            self::ZAR => '🇿🇦',
            self::XOF => '🌍',
            self::XAF => '🌍',
            self::EGP => '🇪🇬',
            self::MAD => '🇲🇦',
            self::TZS => '🇹🇿',
            self::UGX => '🇺🇬',
            self::RWF => '🇷🇼',
            self::ZMW => '🇿🇲',
            self::MZN => '🇲🇿',
            self::BWP => '🇧🇼',
            self::NAD => '🇳🇦',
            self::MWK => '🇲🇼',
            self::AOA => '🇦🇴',
            self::ETB => '🇪🇹',
            self::DZD => '🇩🇿',
            self::TND => '🇹🇳',
            self::LYD => '🇱🇾',
            self::SDG => '🇸🇩',
            self::SSP => '🇸🇸',
            self::SOS => '🇸🇴',
            self::DJF => '🇩🇯',
            self::ERN => '🇪🇷',
            self::GMD => '🇬🇲',
            self::GNF => '🇬🇳',
            self::LRD => '🇱🇷',
            self::SLE => '🇸🇱',
            self::CVE => '🇨🇻',
            self::STN => '🇸🇹',
            self::MRU => '🇲🇷',
            self::CDF => '🇨🇩',
            self::BIF => '🇧🇮',
            self::KMF => '🇰🇲',
            self::MGA => '🇲🇬',
            self::MUR => '🇲🇺',
            self::SCR => '🇸🇨',
            self::SZL => '🇸🇿',
            self::LSL => '🇱🇸',
            self::ZWL => '🇿🇼',
        };
    }

    public function country(): string
    {
        return match ($this) {
            self::NGN => 'Nigeria',
            self::USD => 'United States',
            self::GBP => 'United Kingdom',
            self::EUR => 'Euro area',
            self::GHS => 'Ghana',
            self::KES => 'Kenya',
            self::ZAR => 'South Africa',
            self::XOF => 'West African Economic and Monetary Union',
            self::XAF => 'Central African Economic and Monetary Community',
            self::EGP => 'Egypt',
            self::MAD => 'Morocco',
            self::TZS => 'Tanzania',
            self::UGX => 'Uganda',
            self::RWF => 'Rwanda',
            self::ZMW => 'Zambia',
            self::MZN => 'Mozambique',
            self::BWP => 'Botswana',
            self::NAD => 'Namibia',
            self::MWK => 'Malawi',
            self::AOA => 'Angola',
            self::ETB => 'Ethiopia',
            self::DZD => 'Algeria',
            self::TND => 'Tunisia',
            self::LYD => 'Libya',
            self::SDG => 'Sudan',
            self::SSP => 'South Sudan',
            self::SOS => 'Somalia',
            self::DJF => 'Djibouti',
            self::ERN => 'Eritrea',
            self::GMD => 'Gambia',
            self::GNF => 'Guinea',
            self::LRD => 'Liberia',
            self::SLE => 'Sierra Leone',
            self::CVE => 'Cabo Verde',
            self::STN => 'São Tomé and Príncipe',
            self::MRU => 'Mauritania',
            self::CDF => 'Democratic Republic of the Congo',
            self::BIF => 'Burundi',
            self::KMF => 'Comoros',
            self::MGA => 'Madagascar',
            self::MUR => 'Mauritius',
            self::SCR => 'Seychelles',
            self::SZL => 'Eswatini',
            self::LSL => 'Lesotho',
            self::ZWL => 'Zimbabwe',
        };
    }

    public function isAfrican(): bool
    {
        return $this !== self::USD && $this !== self::GBP && $this !== self::EUR;
    }

    /**
     * @return array<int, self>
     */
    public static function african(): array
    {
        return array_values(array_filter(self::cases(), fn (self $currency): bool => $currency->isAfrican()));
    }

    /**
     * @return array<int, self>
     */
    public static function collectionCurrencies(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $currency): bool => $currency->isAfrican() || $currency === self::USD,
        ));
    }

    /**
     * @return array<int, self>
     */
    public static function settlementCurrencies(): array
    {
        return [self::NGN];
    }

    public static function fromCode(string $code): ?self
    {
        return self::tryFrom(strtoupper(trim($code)));
    }
}
