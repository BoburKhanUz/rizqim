// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ways_out7.g.dart';

@JsonSerializable()
class WaysOut7 {
  const WaysOut7({required this.mark, required this.refund});

  factory WaysOut7.fromJson(Map<String, Object?> json) =>
      _$WaysOut7FromJson(json);

  final bool mark;
  final bool refund;

  Map<String, Object?> toJson() => _$WaysOut7ToJson(this);
}
