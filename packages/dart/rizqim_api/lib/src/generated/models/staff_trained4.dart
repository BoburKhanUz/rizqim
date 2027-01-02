// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff_trained4.g.dart';

@JsonSerializable()
class StaffTrained4 {
  const StaffTrained4({required this.done, required this.at});

  factory StaffTrained4.fromJson(Map<String, Object?> json) =>
      _$StaffTrained4FromJson(json);

  final bool done;
  final String? at;

  Map<String, Object?> toJson() => _$StaffTrained4ToJson(this);
}
