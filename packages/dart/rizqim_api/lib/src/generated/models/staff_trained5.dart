// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff_trained5.g.dart';

@JsonSerializable()
class StaffTrained5 {
  const StaffTrained5({required this.done, required this.at});

  factory StaffTrained5.fromJson(Map<String, Object?> json) =>
      _$StaffTrained5FromJson(json);

  final bool done;
  final String? at;

  Map<String, Object?> toJson() => _$StaffTrained5ToJson(this);
}
