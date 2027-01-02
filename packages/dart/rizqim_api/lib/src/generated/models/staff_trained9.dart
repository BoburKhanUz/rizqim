// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff_trained9.g.dart';

@JsonSerializable()
class StaffTrained9 {
  const StaffTrained9({required this.done, required this.at});

  factory StaffTrained9.fromJson(Map<String, Object?> json) =>
      _$StaffTrained9FromJson(json);

  final bool done;
  final String? at;

  Map<String, Object?> toJson() => _$StaffTrained9ToJson(this);
}
