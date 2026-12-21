// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'delivered_count3.g.dart';

@JsonSerializable()
class DeliveredCount3 {
  const DeliveredCount3({required this.absolute, required this.percent});

  factory DeliveredCount3.fromJson(Map<String, Object?> json) =>
      _$DeliveredCount3FromJson(json);

  final int absolute;
  final int? percent;

  Map<String, Object?> toJson() => _$DeliveredCount3ToJson(this);
}
