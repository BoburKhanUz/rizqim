// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff_trained10.g.dart';

@JsonSerializable()
class StaffTrained10 {
  const StaffTrained10({required this.done, required this.at});

  factory StaffTrained10.fromJson(Map<String, Object?> json) =>
      _$StaffTrained10FromJson(json);

  final bool done;
  final String? at;

  Map<String, Object?> toJson() => _$StaffTrained10ToJson(this);
}
