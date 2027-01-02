// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'alarm9.g.dart';

@JsonSerializable()
class Alarm9 {
  const Alarm9({required this.done, required this.staffName});

  factory Alarm9.fromJson(Map<String, Object?> json) => _$Alarm9FromJson(json);

  final bool done;
  @JsonKey(name: 'staff_name')
  final String? staffName;

  Map<String, Object?> toJson() => _$Alarm9ToJson(this);
}
