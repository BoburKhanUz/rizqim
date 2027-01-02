// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'alarm8.g.dart';

@JsonSerializable()
class Alarm8 {
  const Alarm8({required this.done, required this.staffName});

  factory Alarm8.fromJson(Map<String, Object?> json) => _$Alarm8FromJson(json);

  final bool done;
  @JsonKey(name: 'staff_name')
  final String? staffName;

  Map<String, Object?> toJson() => _$Alarm8ToJson(this);
}
