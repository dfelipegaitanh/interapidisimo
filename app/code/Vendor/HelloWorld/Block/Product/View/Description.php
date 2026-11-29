<?php

declare(strict_types=1);

namespace Vendor\HelloWorld\Block\Product\View;

use Magento\Catalog\Block\Product\View\Description as CoreDescription;

class Description extends CoreDescription
{
    public function toHtml()
    {
        $html = parent::toHtml();

        if (trim($html) !== '' && $this->getNameInLayout() === 'product.info.description') {
            $html .= '<p>Descripción modificada por Vendor_Module</p>';
        }

        return $html;
    }
}
