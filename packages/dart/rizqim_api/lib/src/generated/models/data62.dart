// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'delivery_state.dart';
import 'pickup6.dart';
import 'dropoff6.dart';
import 'customer6.dart';
import 'items6.dart';
import 'payment6.dart';
import 'confirmation_mode.dart';
import 'flags6.dart';
import 'fail6.dart';
import 'handover6.dart';
import 'times6.dart';
import 'store4.dart';

part 'data62.g.dart';

@JsonSerializable()
class Data62 {
  const Data62({
    required this.uuid,
    required this.orderUuid,
    required this.orderCode,
    required this.state,
    required this.version,
    required this.sequence,
    required this.offerExpiresAt,
    required this.pickup,
    required this.dropoff,
    required this.customer,
    required this.items,
    required this.payment,
    required this.confirmation,
    required this.codeAttemptsLeft,
    required this.earning,
    required this.flags,
    required this.fail,
    required this.handover,
    required this.times,
    required this.foodLostAt,
    required this.foodLostCharged,
    required this.store,
  });

  factory Data62.fromJson(Map<String, Object?> json) => _$Data62FromJson(json);

  final String uuid;
  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  @JsonKey(name: 'order_code')
  final String orderCode;
  final DeliveryState state;
  final int version;
  final int sequence;
  @JsonKey(name: 'offer_expires_at')
  final String? offerExpiresAt;
  final Pickup6 pickup;
  final Dropoff6? dropoff;
  final Customer6? customer;
  final List<Items6> items;
  final Payment6 payment;
  final ConfirmationMode confirmation;
  @JsonKey(name: 'code_attempts_left')
  final int? codeAttemptsLeft;
  final String? earning;
  final Flags6 flags;
  final Fail6? fail;
  final Handover6? handover;
  final Times6 times;
  @JsonKey(name: 'food_lost_at')
  final String? foodLostAt;
  @JsonKey(name: 'food_lost_charged')
  final String? foodLostCharged;
  final Store4 store;

  Map<String, Object?> toJson() => _$Data62ToJson(this);
}
