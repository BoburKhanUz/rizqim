// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_me_deletion_request_body.g.dart';

@JsonSerializable()
class V1MeDeletionRequestBody {
  const V1MeDeletionRequestBody({this.code, this.forfeitKeshbek});

  factory V1MeDeletionRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1MeDeletionRequestBodyFromJson(json);

  final String? code;
  @JsonKey(name: 'forfeit_keshbek')
  final bool? forfeitKeshbek;

  Map<String, Object?> toJson() => _$V1MeDeletionRequestBodyToJson(this);
}
