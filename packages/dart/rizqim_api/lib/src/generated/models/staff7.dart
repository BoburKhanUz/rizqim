// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff7.g.dart';

@JsonSerializable()
class Staff7 {
  const Staff7({required this.self, required this.name, required this.phone});

  factory Staff7.fromJson(Map<String, Object?> json) => _$Staff7FromJson(json);

  final bool self;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Staff7ToJson(this);
}
