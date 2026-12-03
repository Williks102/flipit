<?php

namespace App\Exceptions;

use RuntimeException;

/** Le prestataire de paiement (Paystack, FeexPay) a refusé ou n'a pas pu traiter la requête. */
class PaymentGatewayException extends RuntimeException {}
