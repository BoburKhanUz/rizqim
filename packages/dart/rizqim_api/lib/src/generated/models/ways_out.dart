// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ways_out.g.dart';

@JsonSerializable()
class WaysOut {
  const WaysOut({required this.mark, required this.refund});

  factory WaysOut.fromJson(Map<String, Object?> json) =>
      _$WaysOutFromJson(json);

  final bool mark;
  final bool refund;

  Map<String, Object?> toJson() => _$WaysOutToJson(this);
}
