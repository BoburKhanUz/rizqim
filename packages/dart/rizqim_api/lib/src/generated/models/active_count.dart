// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'active_count.g.dart';

@JsonSerializable()
class ActiveCount {
  const ActiveCount({required this.absolute, required this.percent});

  factory ActiveCount.fromJson(Map<String, Object?> json) =>
      _$ActiveCountFromJson(json);

  final int absolute;
  final int? percent;

  Map<String, Object?> toJson() => _$ActiveCountToJson(this);
}
