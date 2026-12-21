// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'top.g.dart';

@JsonSerializable()
class Top {
  const Top({
    required this.key,
    required this.name,
    required this.phone,
    required this.orders,
    required this.revenue,
    required this.lastOrderOn,
  });

  factory Top.fromJson(Map<String, Object?> json) => _$TopFromJson(json);

  final String key;
  final String name;
  final String? phone;
  final int orders;
  final String revenue;
  @JsonKey(name: 'last_order_on')
  final String lastOrderOn;

  Map<String, Object?> toJson() => _$TopToJson(this);
}
