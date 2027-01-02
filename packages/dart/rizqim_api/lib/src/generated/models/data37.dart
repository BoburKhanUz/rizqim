// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'delivery_state.dart';
import 'pickup2.dart';
import 'dropoff2.dart';
import 'customer2.dart';
import 'items2.dart';
import 'payment2.dart';
import 'confirmation_mode.dart';
import 'flags2.dart';
import 'fail2.dart';
import 'handover2.dart';
import 'times2.dart';

part 'data37.g.dart';

@JsonSerializable()
class Data37 {
  const Data37({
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
  });

  factory Data37.fromJson(Map<String, Object?> json) => _$Data37FromJson(json);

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
  final Pickup2 pickup;
  final Dropoff2? dropoff;
  final Customer2? customer;
  final List<Items2> items;
  final Payment2 payment;
  final ConfirmationMode confirmation;
  @JsonKey(name: 'code_attempts_left')
  final int? codeAttemptsLeft;
  final String? earning;
  final Flags2 flags;
  final Fail2? fail;
  final Handover2? handover;
  final Times2 times;
  @JsonKey(name: 'food_lost_at')
  final String? foodLostAt;
  @JsonKey(name: 'food_lost_charged')
  final String? foodLostCharged;

  Map<String, Object?> toJson() => _$Data37ToJson(this);
}
