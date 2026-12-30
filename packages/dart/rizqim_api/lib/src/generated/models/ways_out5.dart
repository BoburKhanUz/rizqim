// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ways_out5.g.dart';

@JsonSerializable()
class WaysOut5 {
  const WaysOut5({required this.mark, required this.refund});

  factory WaysOut5.fromJson(Map<String, Object?> json) =>
      _$WaysOut5FromJson(json);

  final bool mark;
  final bool refund;

  Map<String, Object?> toJson() => _$WaysOut5ToJson(this);
}
