// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data494.g.dart';

@JsonSerializable()
class Data494 {
  const Data494({required this.orderUuid, required this.amount});

  factory Data494.fromJson(Map<String, Object?> json) =>
      _$Data494FromJson(json);

  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  final String amount;

  Map<String, Object?> toJson() => _$Data494ToJson(this);
}
