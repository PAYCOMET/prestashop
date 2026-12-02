<?php
/**
 * 2007-2019 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 *  @author     PAYCOMET <info@paycomet.com>
 *  @copyright  2019 PAYTPV ON LINE ENTIDAD DE PAGO S.L
 *  @license    http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class PaytpvActionsModuleFrontController extends ModuleFrontController
{
    public function postProcess()
    {
        if (
            $_SERVER['REQUEST_METHOD'] !== 'POST'
            || !hash_equals(Tools::getToken(false), (string) Tools::getValue('token'))
        ) {
            exit(0);
        }

        if (Tools::getValue('process') == 'removeCard') {
            $this->processRemoveCard();
        }

        if (Tools::getValue('process') == 'saveDescriptionCard') {
            $this->saveDescriptionCard();
        }

        if (Tools::getValue('process') == 'cancelSuscription') {
            $this->processCancelSuscription();
        }

        if (Tools::getValue('process') == 'addCard') {
            $this->processAddCard();
        }

        if (Tools::getValue('process') == 'saveOrderInfo') {
            $this->processSaverOrderInfo();
        }

        if (Tools::getValue('process') == 'suscribe') {
            $this->processSuscribe();
        }
        exit(0);
    }

    /**
     * Remove card
     */
    public function processRemoveCard()
    {
        /** @var Paytpv $paytpv */
        $paytpv = $this->module;

        $paytpv_iduser = $this->getCustomerCardIduser();
        if ($paytpv_iduser !== false && $paytpv->removeCard($paytpv_iduser)) {
            echo '0';
            exit(0);
        }
        echo '1';
        exit(0);
    }

    /**
     * Remove card
     */
    public function saveDescriptionCard()
    {
        $paytpv_iduser = $this->getCustomerCardIduser();
        if ($paytpv_iduser !== false && PaytpvCustomer::saveCustomerCarDesc(
            (int) $this->context->customer->id,
            $paytpv_iduser,
            Tools::getValue('card_desc')
        )) {
            echo '0';
            exit(0);
        }
        echo '1';
        exit(0);
    }

    private function getCustomerCardIduser()
    {
        $id_customer = (int) $this->context->customer->id;

        foreach (PaytpvCustomer::getCardsCustomer($id_customer) as $card) {
            if (hash_equals($card['CARD_ID'], (string) Tools::getValue('paytpv_iduser'))) {
                return $card['IDUSER'];
            }
        }

        return false;
    }

    /**
     * Remove suscription
     */
    public function processCancelSuscription()
    {
        /** @var Paytpv $paytpv */
        $paytpv = $this->module;
        $res = $paytpv->cancelSuscription(Tools::getValue('id_suscription'));
        echo json_encode($res);
    }

    /**
     * add Card
     */
    public function processAddCard()
    {
        /** @var Paytpv $paytpv */
        $paytpv = $this->module;

        $id_cart = Tools::getValue('id_cart');

        $cart = new Cart($id_cart);

        $paytpv_agree = Tools::getValue('paytpv_agree');
        $suscripcion = 0;
        $periodicity = 0;
        $cycles = 0;

        // Valor de compra
        $id_currency = (int) Configuration::get('PS_CURRENCY_DEFAULT');

        if (!is_object($this->context->currency)) {
            $this->context->currency = new Currency($id_currency);
        }

        $datos_pedido = $paytpv->terminalCurrency($cart);
        $importe = $datos_pedido['importe'];
        $dcc = $datos_pedido['dcc'];
        $currency_iso_code = $datos_pedido['currency_iso_code'];
        $idterminal = $datos_pedido['idterminal'];

        $values = [
            'id_cart' => $cart->id,
            'key' => $this->context->customer->secure_key,
        ];

        $ssl = Configuration::get('PS_SSL_ENABLED');

        $URLOK = $this->context->link->getModuleLink($paytpv->name, 'urlok', $values, $ssl);
        $URLKO = $this->context->link->getModuleLink($paytpv->name, 'urlko', $values, $ssl);

        $paytpv_order_ref = str_pad((string) $cart->id, 8, '0', STR_PAD_LEFT);

        $language = $paytpv->getPaycometLang($this->context->language->language_code);

        $secure_pay = true;

        $arrReturn = [];
        $arrReturn['error'] = 1;
        if (PaytpvOrderInfo::saveOrderInfo(
            (int) $this->context->customer->id,
            $cart->id,
            $paytpv_agree,
            $suscripcion,
            $periodicity,
            $cycles,
            0
        )) {
            $OPERATION = ($dcc == 1) ? 116 : 1;

            if ($paytpv->apikey != '') {
                include_once _PS_MODULE_DIR_ . '/paytpv/classes/PaycometApiRest.php';

                $userInteraction = '1';
                $merchantData = $paytpv->getMerchantData($cart);
                $productDescription = isset($this->context->customer->email) ? $this->context->customer->email : '';

                $score = $paytpv->transactionScore($cart);
                $scoring = $score['score'];

                try {
                    $apiRest = new PaycometApiRest($paytpv->apikey, $paytpv->paycometHeader);

                    $payment = [
                        'terminal' => (int) $idterminal,
                        'order' => (string) $paytpv_order_ref,
                        'methods' => [1],
                        'amount' => (string) $importe,
                        'currency' => (string) $currency_iso_code,
                        'userInteraction' => (int) $userInteraction,
                        'secure' => (int) $secure_pay,
                        'merchantData' => $merchantData,
                        'productDescription' => $productDescription,
                        'urlOk' => $URLOK,
                        'urlKo' => $URLKO,
                    ];

                    if ($scoring != null) {
                        $payment['scoring'] = (int) $scoring;
                    }

                    $formResponse = $apiRest->form(
                        $OPERATION,
                        $language,
                        $idterminal,
                        null,
                        $payment
                    );

                    $url_paytpv = '';
                    if (isset($formResponse->errorCode) && $formResponse->errorCode == 0) {
                        $url_paytpv = isset($formResponse->challengeUrl) ? $formResponse->challengeUrl : '';
                    }
                } catch (Exception $e) {
                    $url_paytpv = '';
                }
            } else {
                $url_paytpv = '';
            }
            $arrReturn['error'] = 0;
            $arrReturn['url'] = $url_paytpv;
        }

        echo json_encode($arrReturn);
    }

    /**
     * save Card
     */
    public function processSaverOrderInfo()
    {
        $id_cart = Tools::getValue('id_cart');

        $cart = new Cart($id_cart);

        $paytpv_agree = Tools::getValue('paytpv_agree');
        $suscripcion = Tools::getValue('paytpv_suscripcion');
        $periodicity = Tools::getValue('paytpv_periodicity');
        $cycles = Tools::getValue('paytpv_cycles');

        $arrReturn = [];
        $arrReturn['error'] = 1;

        if (PaytpvOrderInfo::saveOrderInfo(
            (int) $this->context->customer->id,
            $cart->id,
            $paytpv_agree,
            $suscripcion,
            $periodicity,
            $cycles,
            0
        )) {
            $arrReturn['error'] = 0;
        }

        echo json_encode($arrReturn);
    }

    /**
     * add Card
     */
    public function processSuscribe()
    {
        /** @var Paytpv $paytpv */
        $paytpv = $this->module;

        $id_cart = Tools::getValue('id_cart');

        $cart = new Cart($id_cart);

        $paytpv_agree = Tools::getValue('paytpv_agree');
        $suscripcion = Tools::getValue('paytpv_suscripcion');
        $periodicity = Tools::getValue('paytpv_periodicity');
        $cycles = Tools::getValue('paytpv_cycles');

        // Valor de compra
        $id_currency = (int) Configuration::get('PS_CURRENCY_DEFAULT');

        if (!is_object($this->context->currency)) {
            $this->context->currency = new Currency($id_currency);
        }

        $datos_pedido = $paytpv->terminalCurrency($cart);
        $importe = $datos_pedido['importe'];
        $currency_iso_code = $datos_pedido['currency_iso_code'];
        $idterminal = $datos_pedido['idterminal'];

        $values = [
            'id_cart' => $cart->id,
            'key' => $this->context->customer->secure_key,
        ];

        $ssl = Configuration::get('PS_SSL_ENABLED');

        $URLOK = $this->context->link->getModuleLink($paytpv->name, 'urlok', $values, $ssl);
        $URLKO = $this->context->link->getModuleLink($paytpv->name, 'urlko', $values, $ssl);

        $paytpv_order_ref = str_pad((string) $cart->id, 8, '0', STR_PAD_LEFT);

        $secure_pay = true;

        $arrReturn = [];
        $arrReturn['error'] = 1;
        if (PaytpvOrderInfo::saveOrderInfo(
            (int) $this->context->customer->id,
            $cart->id,
            $paytpv_agree,
            $suscripcion,
            $periodicity,
            $cycles,
            0
        )) {
            $OPERATION = 9;
            $subscription_startdate = date('Ymd');
            $susc_periodicity = $periodicity;
            $subs_cycles = $cycles;

            // Si es indefinido, ponemos como fecha tope la fecha + 10 años.
            if ($subs_cycles == 0) {
                $subscription_enddate = date('Y') + 5 . date('m') . date('d');
            } else {
                // Dias suscripcion
                $dias_subscription = $subs_cycles * $susc_periodicity;
                $subscription_enddate = date('Ymd', strtotime('+' . $dias_subscription . ' days'));
            }

            $language = $paytpv->getPaycometLang($this->context->language->language_code);

            $score = $paytpv->transactionScore($cart);
            $scoring = $score['score'];

            if ($paytpv->apikey != '') {
                include_once _PS_MODULE_DIR_ . '/paytpv/classes/PaycometApiRest.php';

                $merchantData = $paytpv->getMerchantData($cart);
                $productDescription = isset($this->context->customer->email) ? $this->context->customer->email : '';

                $userInteraction = '1';

                try {
                    $apiRest = new PaycometApiRest($paytpv->apikey, $paytpv->paycometHeader);

                    $payment = [
                        'terminal' => (int) $idterminal,
                        'order' => (string) $paytpv_order_ref,
                        'amount' => (string) $importe,
                        'currency' => (string) $currency_iso_code,
                        'userInteraction' => (int) $userInteraction,
                        'secure' => (int) $secure_pay,
                        'merchantData' => $merchantData,
                        'productDescription' => $productDescription,
                        'urlOk' => $URLOK,
                        'urlKo' => $URLKO,
                    ];

                    if ($scoring != null) {
                        $payment['scoring'] = (int) $scoring;
                    }
                    $subscription = [
                        'startDate' => (string) $subscription_startdate,
                        'endDate' => (string) $subscription_enddate,
                        'periodicity' => $susc_periodicity,
                    ];

                    $formResponse = $apiRest->form(
                        $OPERATION,
                        $language,
                        $idterminal,
                        null,
                        $payment,
                        $subscription
                    );

                    $url_paytpv = '';
                    if (isset($formResponse->errorCode) && $formResponse->errorCode == 0) {
                        $url_paytpv = isset($formResponse->challengeUrl) ? $formResponse->challengeUrl : '';
                    }
                } catch (Exception $e) {
                    $url_paytpv = '';
                }
            } else {
                $url_paytpv = '';
            }

            $arrReturn['error'] = 0;
            $arrReturn['url'] = $url_paytpv;
        }

        echo json_encode($arrReturn);
    }
}
