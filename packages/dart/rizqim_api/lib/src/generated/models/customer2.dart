// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'customer2.g.dart';

@JsonSerializable()
class Customer2 {
  const Customer2({required this.firstName, required this.phone});

  factory Customer2.fromJson(Map<String, Object?> json) =>
      _$Customer2FromJson(json);

  @JsonKey(name: 'first_name')
  final String? firstName;
  final String? phone;

  Map<String, Object?> toJson() => _$Customer2ToJson(this);
}
