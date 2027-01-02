// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'release.dart';
import 'links.dart';

part 'data20.g.dart';

@JsonSerializable()
class Data20 {
  const Data20({
    required this.enabled,
    required this.release,
    required this.links,
  });

  factory Data20.fromJson(Map<String, Object?> json) => _$Data20FromJson(json);

  final bool enabled;
  final Release release;
  final Links links;

  Map<String, Object?> toJson() => _$Data20ToJson(this);
}
