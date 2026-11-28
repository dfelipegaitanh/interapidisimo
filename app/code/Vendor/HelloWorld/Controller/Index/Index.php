<?php

declare(strict_types=1);

namespace Vendor\HelloWorld\Controller\Index;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly RawFactory $rawFactory
    ) {
    }

    public function execute(): ResultInterface
    {
        return $this->rawFactory->create()
            ->setHeader('Content-Type', 'text/plain; charset=UTF-8', true)
            ->setContents('Hola Mundo desde mi módulo');
    }
}
