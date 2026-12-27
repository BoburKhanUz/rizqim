// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'packaging_lines10.dart';
import 'banquet_lines6.dart';
import 'fiscal33.dart';
import 'items38.dart';
import 'payments40.dart';
import 'tips8.dart';
import 'ticket11.dart';

part 'bills2.g.dart';

@JsonSerializable()
class Bills2 {
  const Bills2({
    required this.uuid,
    required this.orderUuid,
    required this.number,
    required this.status,
    required this.splitMode,
    required this.subtotal,
    required this.discount,
    required this.roomFeeAmount,
    required this.minSpendTopupAmount,
    required this.serviceChargeAmount,
    required this.placeFeeAmount,
    required this.packagingAmount,
    required this.packagingLines,
    required this.banquetAmount,
    required this.banquetLines,
    required this.total,
    required this.paidAmount,
    required this.dueAmount,
    required this.guestsShare,
    required this.seatNo,
    required this.perGuestAmount,
    required this.printedCount,
    required this.printedAt,
    required this.paidAt,
    required this.fiscal,
    required this.items,
    required this.payments,
    required this.tipsAmount,
    required this.tips,
    required this.serviceChargeNotice,
    required this.ticket,
    required this.createdAt,
  });

  factory Bills2.fromJson(Map<String, Object?> json) => _$Bills2FromJson(json);

  final String uuid;
  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  final int number;
  final String status;
  @JsonKey(name: 'split_mode')
  final String splitMode;
  final String subtotal;
  final String discount;
  @JsonKey(name: 'room_fee_amount')
  final String roomFeeAmount;
  @JsonKey(name: 'min_spend_topup_amount')
  final String minSpendTopupAmount;
  @JsonKey(name: 'service_charge_amount')
  final String serviceChargeAmount;
  @JsonKey(name: 'place_fee_amount')
  final String placeFeeAmount;
  @JsonKey(name: 'packaging_amount')
  final String packagingAmount;
  @JsonKey(name: 'packaging_lines')
  final List<PackagingLines10> packagingLines;
  @JsonKey(name: 'banquet_amount')
  final String banquetAmount;
  @JsonKey(name: 'banquet_lines')
  final List<BanquetLines6> banquetLines;
  final String total;
  @JsonKey(name: 'paid_amount')
  final String paidAmount;
  @JsonKey(name: 'due_amount')
  final String dueAmount;
  @JsonKey(name: 'guests_share')
  final int? guestsShare;
  @JsonKey(name: 'seat_no')
  final int? seatNo;
  @JsonKey(name: 'per_guest_amount')
  final String? perGuestAmount;
  @JsonKey(name: 'printed_count')
  final int printedCount;
  @JsonKey(name: 'printed_at')
  final String? printedAt;
  @JsonKey(name: 'paid_at')
  final String? paidAt;
  final Fiscal33 fiscal;
  final List<Items38> items;
  final List<Payments40> payments;
  @JsonKey(name: 'tips_amount')
  final String tipsAmount;
  final List<Tips8> tips;
  @JsonKey(name: 'service_charge_notice')
  final String? serviceChargeNotice;
  final Ticket11? ticket;
  @JsonKey(name: 'created_at')
  final String? createdAt;

  Map<String, Object?> toJson() => _$Bills2ToJson(this);
}
