// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ways_out4.g.dart';

@JsonSerializable()
class WaysOut4 {
  const WaysOut4({required this.mark, required this.refund});

  factory WaysOut4.fromJson(Map<String, Object?> json) =>
      _$WaysOut4FromJson(json);

  final bool mark;
  final bool refund;

  Map<String, Object?> toJson() => _$WaysOut4ToJson(this);
}
