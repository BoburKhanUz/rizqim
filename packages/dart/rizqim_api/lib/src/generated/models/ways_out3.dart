// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ways_out3.g.dart';

@JsonSerializable()
class WaysOut3 {
  const WaysOut3({required this.mark, required this.refund});

  factory WaysOut3.fromJson(Map<String, Object?> json) =>
      _$WaysOut3FromJson(json);

  final bool mark;
  final bool refund;

  Map<String, Object?> toJson() => _$WaysOut3ToJson(this);
}
