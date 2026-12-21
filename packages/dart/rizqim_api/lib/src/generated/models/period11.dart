// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'period11.g.dart';

@JsonSerializable()
class Period11 {
  const Period11({
    required this.from,
    required this.to,
    required this.days,
    required this.timezone,
    required this.basis,
    required this.groupBy,
  });

  factory Period11.fromJson(Map<String, Object?> json) =>
      _$Period11FromJson(json);

  final String from;
  final String to;
  final int days;
  final String timezone;
  final String basis;
  @JsonKey(name: 'group_by')
  final String groupBy;

  Map<String, Object?> toJson() => _$Period11ToJson(this);
}
