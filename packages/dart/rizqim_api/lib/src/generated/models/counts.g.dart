// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'counts.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Counts _$CountsFromJson(Map<String, dynamic> json) => Counts(
  draft: (json['draft'] as num).toInt(),
  lead: (json['lead'] as num).toInt(),
  agreed: (json['agreed'] as num).toInt(),
  inReview: (json['in_review'] as num).toInt(),
  returned: (json['returned'] as num).toInt(),
  approved: (json['approved'] as num).toInt(),
  open: (json['open'] as num).toInt(),
  released: (json['released'] as num).toInt(),
);

Map<String, dynamic> _$CountsToJson(Counts instance) => <String, dynamic>{
  'draft': instance.draft,
  'lead': instance.lead,
  'agreed': instance.agreed,
  'in_review': instance.inReview,
  'returned': instance.returned,
  'approved': instance.approved,
  'open': instance.open,
  'released': instance.released,
};
