// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'revenue2.g.dart';

@JsonSerializable()
class Revenue2 {
  const Revenue2({required this.absolute, required this.percent});

  factory Revenue2.fromJson(Map<String, Object?> json) =>
      _$Revenue2FromJson(json);

  final String absolute;
  final int? percent;

  Map<String, Object?> toJson() => _$Revenue2ToJson(this);
}
