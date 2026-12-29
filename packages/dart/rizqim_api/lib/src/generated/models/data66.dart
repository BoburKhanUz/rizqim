// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'preferences2.dart';

part 'data66.g.dart';

@JsonSerializable()
class Data66 {
  const Data66({required this.preferences});

  factory Data66.fromJson(Map<String, Object?> json) => _$Data66FromJson(json);

  final List<Preferences2> preferences;

  Map<String, Object?> toJson() => _$Data66ToJson(this);
}
