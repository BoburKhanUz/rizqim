// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff_trained8.g.dart';

@JsonSerializable()
class StaffTrained8 {
  const StaffTrained8({required this.done, required this.at});

  factory StaffTrained8.fromJson(Map<String, Object?> json) =>
      _$StaffTrained8FromJson(json);

  final bool done;
  final String? at;

  Map<String, Object?> toJson() => _$StaffTrained8ToJson(this);
}
