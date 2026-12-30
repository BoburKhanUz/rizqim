// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'delivery_state.dart';
import 'pickup5.dart';
import 'dropoff5.dart';
import 'customer5.dart';
import 'items5.dart';
import 'payment5.dart';
import 'confirmation_mode.dart';
import 'flags5.dart';
import 'fail5.dart';
import 'handover5.dart';
import 'times5.dart';
import 'store3.dart';

part 'deliveries3.g.dart';

@JsonSerializable()
class Deliveries3 {
  const Deliveries3({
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

  factory Deliveries3.fromJson(Map<String, Object?> json) =>
      _$Deliveries3FromJson(json);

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
  final Pickup5 pickup;
  final Dropoff5? dropoff;
  final Customer5? customer;
  final List<Items5> items;
  final Payment5 payment;
  final ConfirmationMode confirmation;
  @JsonKey(name: 'code_attempts_left')
  final int? codeAttemptsLeft;
  final String? earning;
  final Flags5 flags;
  final Fail5? fail;
  final Handover5? handover;
  final Times5 times;
  @JsonKey(name: 'food_lost_at')
  final String? foodLostAt;
  @JsonKey(name: 'food_lost_charged')
  final String? foodLostCharged;
  final Store3 store;

  Map<String, Object?> toJson() => _$Deliveries3ToJson(this);
}
