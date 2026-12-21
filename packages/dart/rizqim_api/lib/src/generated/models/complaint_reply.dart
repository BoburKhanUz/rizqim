// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'complaint.dart';
import 'user.dart';

part 'complaint_reply.g.dart';

@JsonSerializable()
class ComplaintReply {
  const ComplaintReply({this.complaint, this.author});

  factory ComplaintReply.fromJson(Map<String, Object?> json) =>
      _$ComplaintReplyFromJson(json);

  final Complaint? complaint;
  final User? author;

  Map<String, Object?> toJson() => _$ComplaintReplyToJson(this);
}
