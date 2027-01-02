// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'stand7.g.dart';

@JsonSerializable()
class Stand7 {
  const Stand7({required this.done, required this.at});

  factory Stand7.fromJson(Map<String, Object?> json) => _$Stand7FromJson(json);

  final bool done;
  final String? at;

  Map<String, Object?> toJson() => _$Stand7ToJson(this);
}
