// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'accepted_by2.g.dart';

@JsonSerializable()
class AcceptedBy2 {
  const AcceptedBy2({required this.id, required this.name});

  factory AcceptedBy2.fromJson(Map<String, Object?> json) =>
      _$AcceptedBy2FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$AcceptedBy2ToJson(this);
}
