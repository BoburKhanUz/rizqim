// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'delivered_count2.g.dart';

@JsonSerializable()
class DeliveredCount2 {
  const DeliveredCount2({required this.absolute, required this.percent});

  factory DeliveredCount2.fromJson(Map<String, Object?> json) =>
      _$DeliveredCount2FromJson(json);

  final int absolute;
  final int? percent;

  Map<String, Object?> toJson() => _$DeliveredCount2ToJson(this);
}
