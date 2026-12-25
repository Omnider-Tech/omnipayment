<?php

declare(strict_types=1);

/**
 * PayFlex uçları. Test ve canlı uç bankaya göredir.
 * Vakıfbank UIService ek işlemlerini kullanır.
 * Ziraat ve İş Bankası MPI, VPOS ve Search uçlarını kullanır.
 */
return [
    'banks' => [
        'vakifbank' => [
            'test' => [
                'enrollment' => 'https://3dsecuretest.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx',
                'three_d_flow' => 'https://inbound.apigatewaytest.vakifbank.com.tr:8443/threeDGateway/startThreeDFlow',
                'vpos' => 'https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx',
                'search' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/Search.aspx',
                'settlement' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/Settlement.aspx',
                'settlement_detail' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/SettlementDetail.aspx',
                'open_batch' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/SucceededOpenBatchTransactions.aspx',
                'search_batch' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/SearchBatchTransactionSum.aspx',
                'edit_batch' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/EditMerchantBatchTransactionSum.aspx',
                'create_customer' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/CreateCustomer.aspx',
                'edit_customer' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/EditCustomer.aspx',
                'create_customer_pan' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/CreateCustomerPan.aspx',
                'edit_customer_pan' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/EditCustomerPan.aspx',
                'delete_customer_pan' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/DeleteCustomerPan.aspx',
                'merchant_services' => 'https://onlineodemetest.vakifbank.com.tr:4443/UIService/MerchantServices.asmx',
            ],
            'live' => [
                'enrollment' => 'https://3dsecure.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx',
                'three_d_flow' => 'https://inbound.apigateway.vakifbank.com.tr:8443/threeDGateway/startThreeDFlow',
                'vpos' => 'https://onlineodeme.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx',
                'search' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/Search.aspx',
                'settlement' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/Settlement.aspx',
                'settlement_detail' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/SettlementDetail.aspx',
                'open_batch' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/SucceededOpenBatchTransactions.aspx',
                'search_batch' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/SearchBatchTransactionSum.aspx',
                'edit_batch' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/EditMerchantBatchTransactionSum.aspx',
                'create_customer' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/CreateCustomer.aspx',
                'edit_customer' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/EditCustomer.aspx',
                'create_customer_pan' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/CreateCustomerPan.aspx',
                'edit_customer_pan' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/EditCustomerPan.aspx',
                'delete_customer_pan' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/DeleteCustomerPan.aspx',
                'merchant_services' => 'https://onlineodeme.vakifbank.com.tr:4443/UIService/MerchantServices.asmx',
            ],
        ],
        'ziraat' => [
            'test' => [
                'enrollment' => 'https://preprod.payflex.com.tr/ZiraatBank/MpiWeb/Enrollment.aspx',
                'vpos' => 'https://preprod.payflex.com.tr/Ziraatbank/VposWeb/v3/Vposreq.aspx',
                'search' => 'https://preprod.payflex.com.tr/ZIRAATBANK/UIWebService/Search.aspx',
            ],
            'live' => [
                'enrollment' => 'https://mpi.ziraatbank.com.tr/Enrollment.aspx',
                'vpos' => 'https://sanalpos.ziraatbank.com.tr/v4/v3/Vposreq.aspx',
                'search' => 'https://sanalpos.ziraatbank.com.tr/v4/UIWebService/Search.aspx',
            ],
        ],
        'isbank' => [
            'test' => [
                'enrollment' => 'https://sanalpos.innova.com.tr/ISBANK/MpiWeb/Enrollment.aspx',
                'vpos' => 'https://sanalpos.innova.com.tr/ISBANK/VposWeb/v3/Vposreq.aspx',
                'search' => 'https://sanalpos.innova.com.tr/ISBANK/UIWebService/Search.aspx',
            ],
            'live' => [
                'enrollment' => 'https://mpi.vpos.isbank.com.tr/Enrollment.aspx',
                'vpos' => 'https://trx.vpos.isbank.com.tr/v3/Vposreq.aspx',
                'search' => 'https://trx.vpos.isbank.com.tr/UIWebService/Search.aspx',
            ],
        ],
    ],
];
