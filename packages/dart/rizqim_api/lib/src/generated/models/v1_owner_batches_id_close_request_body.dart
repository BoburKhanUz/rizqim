// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_owner_batches_id_close_request_body.g.dart';

@JsonSerializable()
class V1OwnerBatchesIdCloseRequestBody {
  const V1OwnerBatchesIdCloseRequestBody({this.empty});

  factory V1OwnerBatchesIdCloseRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerBatchesIdCloseRequestBodyFromJson(json);

  final bool? empty;

  Map<String, Object?> toJson() =>
      _$V1OwnerBatchesIdCloseRequestBodyToJson(this);
}
