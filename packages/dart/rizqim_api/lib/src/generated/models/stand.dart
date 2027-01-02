// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'stand.g.dart';

@JsonSerializable()
class Stand {
  const Stand({required this.done, required this.at});

  factory Stand.fromJson(Map<String, Object?> json) => _$StandFromJson(json);

  final bool done;
  final String? at;

  Map<String, Object?> toJson() => _$StandToJson(this);
}
