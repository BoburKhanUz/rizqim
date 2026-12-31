// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'type6.dart';
import 'status6.dart';
import 'payment_form.dart';
import 'lines69.dart';
import 'payments42.dart';
import 'fiscal_failure_kind.dart';

part 'receipt15.g.dart';

@JsonSerializable()
class Receipt15 {
  const Receipt15({
    required this.uuid,
    required this.type,
    required this.status,
    required this.paymentForm,
    required this.nonFiscal,
    required this.total,
    required this.vatTotal,
    required this.fiscalSign,
    required this.receiptNumber,
    required this.qrUrl,
    required this.terminalId,
    required this.error,
    required this.issuedAt,
    required this.createdAt,
    required this.branchId,
    required this.originalReceiptUuid,
    required this.lines,
    required this.payments,
    this.failureKind,
    this.mayBeRegistered,
    this.provider,
  });

  factory Receipt15.fromJson(Map<String, Object?> json) =>
      _$Receipt15FromJson(json);

  final String uuid;
  final Type6 type;
  final Status6 status;
  @JsonKey(name: 'payment_form')
  final PaymentForm paymentForm;
  @JsonKey(name: 'non_fiscal')
  final bool nonFiscal;
  final String total;
  @JsonKey(name: 'vat_total')
  final String vatTotal;
  @JsonKey(name: 'fiscal_sign')
  final String? fiscalSign;
  @JsonKey(name: 'receipt_number')
  final String? receiptNumber;
  @JsonKey(name: 'qr_url')
  final String? qrUrl;
  @JsonKey(name: 'terminal_id')
  final String? terminalId;
  final String? error;
  @JsonKey(name: 'issued_at')
  final String? issuedAt;
  @JsonKey(name: 'created_at')
  final String? createdAt;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  @JsonKey(name: 'original_receipt_uuid')
  final String? originalReceiptUuid;
  final List<Lines69> lines;
  final List<Payments42> payments;
  @JsonKey(name: 'failure_kind')
  final FiscalFailureKind? failureKind;
  @JsonKey(name: 'may_be_registered')
  final bool? mayBeRegistered;
  final String? provider;

  Map<String, Object?> toJson() => _$Receipt15ToJson(this);
}
