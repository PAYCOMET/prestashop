<?php
/**
 * 2007-2015 PrestaShop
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

class PaytpvAccountModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function init()
    {
        parent::init();
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();

        $breadcrumb['links'][] = [
            'title' => $this->getTranslator()->trans('Your account', [], 'Shop.Theme.Customeraccount'),
            'url' => $this->context->link->getPageLink('my-account', true),
        ];

        return $breadcrumb;
    }

    public function initContent()
    {
        parent::initContent();

        $error = '';

        $this->context->controller->addJqueryPlugin('fancybox');

        if (!$this->context->customer->isLogged()) {
            Tools::redirect('index.php?controller=authentication&redirect=module&module=paytpv&action=account');
        }

        if ($this->context->customer->id) {
            /** @var Paytpv $paytpv */
            $paytpv = $this->module;

            $arrTerminal = PaytpvTerminal::getTerminalByCurrency($this->context->currency->iso_code);
            $idterminal = $arrTerminal['idterminal'];
            $jetid = $arrTerminal['jetid'];

            // SAVE BANKSTORE JET
            $token = Tools::getIsset('paytpvToken') ? Tools::getValue('paytpvToken') : '';

            if ($token && Tools::strlen($token) == 64) {
                $idUser = '';
                $tokenUser = '';
                include_once _PS_MODULE_DIR_ . '/paytpv/classes/PaycometApiRest.php';

                if ($paytpv->apikey != '') {
                    $notify = 2;
                    $apiRest = new PaycometApiRest($paytpv->apikey, $paytpv->paycometHeader);
                    $addUserResponse = $apiRest->addUser(
                        $idterminal,
                        $token,
                        $this->context->cart->id,
                        '',
                        'ES',
                        $notify
                    );
                    $addUserResponseErrorCode = isset($addUserResponse->errorCode) ? $addUserResponse->errorCode : 0;

                    if (isset($addUserResponse->errorCode) && $addUserResponse->errorCode == 0) {
                        $idUser = isset($addUserResponse->idUser) ? $addUserResponse->idUser : '';
                        $tokenUser = isset($addUserResponse->tokenUser) ? $addUserResponse->tokenUser : '';
                    }
                } else {
                    $addUserResponseErrorCode = 1004;
                }

                if ((int) $addUserResponseErrorCode > 0) {
                    $error = $paytpv->l('Cannot operate with given credit card', 'account');
                } else {
                    $result = [];
                    if ($paytpv->apikey != '') {
                        $apiRest = new PaycometApiRest($paytpv->apikey, $paytpv->paycometHeader);
                        $infoUserResponse = $apiRest->infoUser(
                            $idUser,
                            $tokenUser,
                            $idterminal
                        );

                        if (isset($infoUserResponse->errorCode) && $infoUserResponse->errorCode == 0) {
                            $result['DS_MERCHANT_PAN'] = isset($infoUserResponse->pan) ? $infoUserResponse->pan : '';
                            $result['DS_CARD_BRAND'] = isset($infoUserResponse->cardBrand) ? $infoUserResponse->cardBrand : '';
                            $result['DS_MERCHANT_EXPIRYDATE'] = isset($infoUserResponse->expiryDate) ? $infoUserResponse->expiryDate : '';

                            $paytpv->saveCard(
                                (int) $this->context->customer->id,
                                $idUser,
                                $tokenUser,
                                $result['DS_MERCHANT_PAN'],
                                $result['DS_CARD_BRAND'],
                                $result['DS_MERCHANT_EXPIRYDATE']
                            );
                        }
                    }
                }
            }
            // FIN SAVE BANKSTORE JET

            $saved_card = PaytpvCustomer::getCardsCustomer((int) $this->context->customer->id);

            $language = $paytpv->getPaycometLang($this->context->language->language_code);

            $suscriptions = PaytpvSuscription::getSuscriptionCustomer($language, (int) $this->context->customer->id);

            $order = $this->context->customer->id . '_' . $this->context->shop->id;
            $operation = 107;
            $ssl = Configuration::get('PS_SSL_ENABLED');
            $paytpv_integration = (int) Configuration::get('PAYTPV_INTEGRATION');

            $productDescription = isset($this->context->customer->email) ? $this->context->customer->email : '';

            $URLOK = $URLKO = $this->context->link->getModuleLink($paytpv->name, 'account', [], $ssl);

            if ($paytpv->apikey != '') {
                try {
                    $apiRest = new PaycometApiRest($paytpv->apikey, $paytpv->paycometHeader);
                    $formResponse = $apiRest->form(
                        $operation,
                        $language,
                        $idterminal,
                        $productDescription,
                        [
                            'terminal' => (int) $idterminal,
                            'order' => (string) $order,
                            'urlOk' => (string) $URLOK,
                            'urlKo' => (string) $URLKO,
                        ],
                        []
                    );
                    $url_paytpv = '';
                    if (isset($formResponse->errorCode) && $formResponse->errorCode == 0) {
                        $url_paytpv = isset($formResponse->challengeUrl) ? (string) $formResponse->challengeUrl : '';
                    }
                } catch (Exception $e) {
                    $url_paytpv = '';
                }
            } else {
                $url_paytpv = '';
            }
            $paytpv_path = Tools::getShopDomainSsl(true, true) . __PS_BASE_URI__ . 'modules/' . $paytpv->name . '/';

            $this->context->controller->registerStylesheet('paytpv-account', $paytpv_path . 'views/css/account.css', $paytpv->getAssetParams());
            $this->context->controller->registerStylesheet('paytpv-fullscreen', $paytpv_path . 'views/css/fullscreen.css', $paytpv->getAssetParams());
            $this->context->controller->registerJavascript('paytpv-account-js', $paytpv_path . 'views/js/paytpv_account.js', $paytpv->getAssetParams());

            $saved_cards['valid'] = [];
            $saved_cards['invalid'] = [];

            foreach ($saved_card as $key => $val) {
                if ($saved_card[$key]['EXPIRY_DATE'] == '') {
                    if ($paytpv->apikey != '') {
                        try {
                            $apiRest = new PaycometApiRest($paytpv->apikey, $paytpv->paycometHeader);

                            $infoUserResponse = $apiRest->infoUser(
                                $saved_card[$key]['IDUSER'],
                                $saved_card[$key]['TOKEN_USER'],
                                $idterminal
                            );
                            if ($infoUserResponse->errorCode == 0) {
                                $result['DS_MERCHANT_PAN'] = $infoUserResponse->pan;
                                $result['DS_CARD_BRAND'] = $infoUserResponse->cardBrand;
                                $result['DS_MERCHANT_EXPIRYDATE'] = $infoUserResponse->expiryDate;

                                PaytpvCustomer::UpdateCustomerExpiryDate($this->context->customer->id, $saved_card[$key]['IDUSER'], $result['DS_MERCHANT_EXPIRYDATE']);

                                $saved_card[$key] = PaytpvCustomer::getCardsCustomer($this->context->customer->id)[$key];
                            } elseif ($infoUserResponse->errorCode == 1001) {
                                PaytpvCustomer::UpdateCustomerExpiryDate($this->context->customer->id, $saved_card[$key]['IDUSER'], '1900/01');
                            }
                        } catch (Exception $e) {
                        }
                    }
                }
                if (date('Ym') < (string) str_replace('/', '', (string) $saved_card[$key]['EXPIRY_DATE'])) {
                    $saved_cards['valid'][] = $saved_card[$key];
                } else {
                    $saved_cards['invalid'][] = $saved_card[$key];
                }
            }

            $this->context->smarty->assign('url_paytpv', $url_paytpv);
            $this->context->smarty->assign('saved_card', $saved_cards);

            $this->context->smarty->assign('suscriptions', $suscriptions);
            $this->context->smarty->assign('base_dir', __PS_BASE_URI__);

            $this->context->smarty->assign(
                'url_removecard',
                $this->context->link->getModuleLink(
                    'paytpv',
                    'actions',
                    ['process' => 'removeCard'],
                    true
                )
            );
            $this->context->smarty->assign(
                'url_savedesc',
                $this->context->link->getModuleLink(
                    'paytpv',
                    'actions',
                    ['process' => 'saveDescriptionCard'],
                    true
                )
            );
            $this->context->smarty->assign(
                'url_cancelsuscription',
                $this->context->link->getModuleLink(
                    'paytpv',
                    'actions',
                    ['process' => 'cancelSuscription'],
                    true
                )
            );

            $this->context->smarty->assign('newpage_payment', $paytpv->newpage_payment);
            $this->context->smarty->assign('paytpv_integration', $paytpv_integration);
            $this->context->smarty->assign('account', 1);

            $this->context->smarty->assign('jet_id', $jetid);

            $this->context->smarty->assign('jet_lang', $language);

            $this->context->smarty->assign('jet_paytpv', $paytpv->jet_paytpv);

            $this->context->smarty->assign(
                'paytpv_jetid_url',
                $this->context->link->getModuleLink(
                    'paytpv',
                    'account',
                    [],
                    $ssl
                )
            );

            $this->context->smarty->assign('error', $error);

            // Bankstore JET
            if ($paytpv_integration == 1) {
                $this->context->smarty->assign('this_path', Tools::getShopDomainSsl(true, true) . __PS_BASE_URI__ . 'modules/' . $this->module->name . '/');
            }

            $this->context->smarty->assign('status_canceled', $paytpv->l('CANCELLED'));

            $this->context->smarty->assign(
                [
                    'this_path' => Tools::getShopDomainSsl(
                        true,
                        true
                    ) . __PS_BASE_URI__ . 'modules/' . $this->module->name . '/',
                    'base_dir' => __PS_BASE_URI__,
                ]
            );

            $this->setTemplate('module:paytpv/views/templates/front/paytpv-account.tpl');
        }
    }
}
