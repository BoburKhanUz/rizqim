// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'complaint_reply.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ComplaintReply _$ComplaintReplyFromJson(Map<String, dynamic> json) =>
    ComplaintReply(
      complaint: json['complaint'] == null
          ? null
          : Complaint.fromJson(json['complaint'] as Map<String, dynamic>),
      author: json['author'] == null
          ? null
          : User.fromJson(json['author'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$ComplaintReplyToJson(ComplaintReply instance) =>
    <String, dynamic>{
      'complaint': instance.complaint,
      'author': instance.author,
    };
