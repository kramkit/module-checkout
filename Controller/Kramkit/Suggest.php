<?php
declare(strict_types=1);

namespace KramKit\Checkout\Controller\Kramkit;

use KramKit\Checkout\Model\AddressLookup\StreetSuggestions;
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
        private readonly PostalDirectory $directory,
        private readonly StreetSuggestions $streets
    ) {
    }

    public function execute(): ResultInterface
    {
        $result = $this->json->create();
        $result->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
        if (!$this->formKey->validate($this->request) || !$this->config->isEnabled() || !$this->directory->enabled()) {
            return $result->setHttpResponseCode(403)->setData(['suggestions' => []]);
        }
        $country = $this->value('country');
        $data = match ($this->value('lookup')) {
            'street' => $this->streets->find($country, $this->value('query'), $this->value('search')),
            'choice' => $this->streets->choose($country, $this->value('token'), $this->value('query')),
            '', 'postcode' => ['suggestions' => $this->directory->suggest($country, $this->value('postcode'))],
            default => ['suggestions' => []],
        };
        return $result->setData($data);
    }

    private function value(string $key): string
    {
        $value = $this->request->getPostValue($key);
        return is_string($value) ? $value : '';
    }
}
