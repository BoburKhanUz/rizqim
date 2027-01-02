// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'commission.g.dart';

@JsonSerializable()
class Commission {
  const Commission({
    required this.rizqimCourier,
    required this.ownDelivery,
    required this.pickup,
  });

  factory Commission.fromJson(Map<String, Object?> json) =>
      _$CommissionFromJson(json);

  @JsonKey(name: 'rizqim_courier')
  final String rizqimCourier;
  @JsonKey(name: 'own_delivery')
  final String ownDelivery;
  final String pickup;

  Map<String, Object?> toJson() => _$CommissionToJson(this);
}
