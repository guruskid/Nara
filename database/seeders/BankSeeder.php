<?php

namespace Database\Seeders;

use App\Models\Bank;
use Illuminate\Database\Seeder;

class BankSeeder extends Seeder
{
    public function run(): void
    {
        $banks = [
            ['Access Bank', '044'], ['Citibank Nigeria', '023'], ['Ecobank Nigeria', '050'],
            ['Fidelity Bank', '070'], ['First Bank of Nigeria', '011'], ['First City Monument Bank', '214'],
            ['Globus Bank', '00103'], ['Guaranty Trust Bank', '058'], ['Heritage Bank', '030'],
            ['Jaiz Bank', '301'], ['Keystone Bank', '082'], ['Kuda Microfinance Bank', '50211'],
            ['Lotus Bank', '303'], ['Moniepoint MFB', '50515'], ['Optimus Bank', '107'],
            ['OPay Digital Services', '999992'], ['PalmPay', '999991'], ['Parallex Bank', '104'],
            ['Polaris Bank', '076'], ['Providus Bank', '101'], ['Rand Merchant Bank', '502'],
            ['Safe Haven Microfinance Bank', '105'], ['Signature Bank', '106'], ['Sparkle Microfinance Bank', '51310'],
            ['Stanbic IBTC Bank', '221'], ['Standard Chartered Bank', '068'], ['Sterling Bank', '232'],
            ['Suntrust Bank', '100'], ['Titan Trust Bank', '102'], ['Union Bank of Nigeria', '032'],
            ['United Bank for Africa', '033'], ['Unity Bank', '215'], ['VFD Microfinance Bank', '566'],
            ['Wema Bank', '035'], ['Zenith Bank', '057'], ['Carbon', '565'],
            ['FairMoney Microfinance Bank', '51318'], ['Paga', '100002'], ['PocketApp', '100004'],
            ['NowNow', '100003'], ['Coronation Merchant Bank', '559'], ['Eyowo', '50126'],
        ];

        foreach ($banks as $index => [$name, $code]) {
            Bank::updateOrCreate(
                ['country' => 'NG', 'code' => $code],
                [
                    'name' => $name,
                    'currency' => 'NGN',
                    'active' => true,
                    'sort_order' => $index,
                ],
            );
        }
    }
}
