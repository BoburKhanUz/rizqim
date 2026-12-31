// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data476.g.dart';

@JsonSerializable()
class Data476 {
  const Data476({required this.orderUuid, required this.amount});

  factory Data476.fromJson(Map<String, Object?> json) =>
      _$Data476FromJson(json);

  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  final String amount;

  Map<String, Object?> toJson() => _$Data476ToJson(this);
}
