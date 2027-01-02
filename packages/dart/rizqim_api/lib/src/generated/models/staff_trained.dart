// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff_trained.g.dart';

@JsonSerializable()
class StaffTrained {
  const StaffTrained({required this.done, required this.at});

  factory StaffTrained.fromJson(Map<String, Object?> json) =>
      _$StaffTrainedFromJson(json);

  final bool done;
  final String? at;

  Map<String, Object?> toJson() => _$StaffTrainedToJson(this);
}
