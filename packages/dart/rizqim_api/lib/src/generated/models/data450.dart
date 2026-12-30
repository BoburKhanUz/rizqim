// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data450.g.dart';

@JsonSerializable()
class Data450 {
  const Data450({required this.orderUuid, required this.amount});

  factory Data450.fromJson(Map<String, Object?> json) =>
      _$Data450FromJson(json);

  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  final String amount;

  Map<String, Object?> toJson() => _$Data450ToJson(this);
}
