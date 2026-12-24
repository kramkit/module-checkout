<?php
declare(strict_types=1);

namespace KramKit\Checkout\Controller\Kramkit;

use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\PostalDirectory;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator;

class Suggest implements HttpPostActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Validator $formKey,
        private readonly JsonFactory $json,
        private readonly Config $config,
        private readonly PostalDirectory $directory
    ) {
    }

    public function execute(): ResultInterface
    {
        $result = $this->json->create();
        $result->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
        if (!$this->formKey->validate($this->request) || !$this->config->isEnabled() || !$this->directory->enabled()) {
            return $result->setHttpResponseCode(403)->setData(['suggestions' => []]);
        }
        $country = $this->request->getPostValue('country');
        $postcode = $this->request->getPostValue('postcode');
        $suggestions = is_string($country) && is_string($postcode)
            ? $this->directory->suggest($country, $postcode) : [];
        return $result->setData(['suggestions' => $suggestions]);
    }
}
