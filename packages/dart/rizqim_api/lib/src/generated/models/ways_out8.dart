// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ways_out8.g.dart';

@JsonSerializable()
class WaysOut8 {
  const WaysOut8({required this.mark, required this.refund});

  factory WaysOut8.fromJson(Map<String, Object?> json) =>
      _$WaysOut8FromJson(json);

  final bool mark;
  final bool refund;

  Map<String, Object?> toJson() => _$WaysOut8ToJson(this);
}
